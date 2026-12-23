/**
 * CRM Unified Premium Controls System
 * Progressively enhances all <select>, <input type="date">, <input type="time">,
 * and <input type="datetime-local"> controls across Light, Dark & Gamification themes
 * while keeping underlying native form inputs, JS setters, validation, and events intact.
 */

const PORTAL_ID = 'crm-ui-floating-portal';
const STATUS_DOT_COLORS = {
    slate: '#64748B',
    blue: '#3B82F6',
    teal: '#14B8A6',
    emerald: '#10B981',
    amber: '#F59E0B',
    rose: '#F43F5E',
    purple: '#8B5CF6',
    indigo: '#6366F1',
    sky: '#0EA5E9',
};

const MONTHS = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December',
];
const MONTHS_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const WEEKDAYS_SHORT = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];

let activeInstance = null;
const instances = new WeakMap();
const pendingSync = new WeakSet();
let lastOpenTimestamp = 0;

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (ch) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;',
    }[ch]));
}

function getSvg(name, cls = 'w-4 h-4') {
    const attrs = `class="${cls}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"`;
    switch (name) {
        case 'chevron-down':
            return `<svg ${attrs}><path d="m6 9 6 6 6-6"/></svg>`;
        case 'chevron-left':
            return `<svg ${attrs}><path d="m15 18-6-6 6-6"/></svg>`;
        case 'chevron-right':
            return `<svg ${attrs}><path d="m9 18 6-6-6-6"/></svg>`;
        case 'check':
            return `<svg ${attrs}><path d="M20 6 9 17l-5-5"/></svg>`;
        case 'search':
            return `<svg ${attrs}><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>`;
        case 'calendar':
            return `<svg ${attrs}><path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/></svg>`;
        case 'clock':
            return `<svg ${attrs}><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>`;
        case 'x':
            return `<svg ${attrs}><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>`;
        default:
            return '';
    }
}

function ensurePortal() {
    let portal = document.getElementById(PORTAL_ID);
    if (!portal) {
        portal = document.createElement('div');
        portal.id = PORTAL_ID;
        document.body.appendChild(portal);
    }
    return portal;
}

function getSizeClass(el) {
    const cls = el.className || '';
    if (/\bpy-1\b/.test(cls)) return 'crm-ctrl-xs';
    if (/\bpy-1\.5\b/.test(cls)) return 'crm-ctrl-sm';
    if (/\bpy-2\b/.test(cls)) return 'crm-ctrl-md';
    return 'crm-ctrl-lg';
}

function extractWidthUtilityClasses(el) {
    const matches = (el.className || '').match(/\b(?:max|min)-w-(?:\[[^\]]+\]|xs|sm|md|lg|xl|full)\b/g);
    return matches ? matches.join(' ') : '';
}

function overrideNativeProp(el, proto, prop, onChange) {
    const desc = Object.getOwnPropertyDescriptor(proto, prop);
    if (!desc || !desc.set || !desc.get) return;
    let internalGuard = false;

    try {
        Object.defineProperty(el, prop, {
            configurable: true,
            enumerable: true,
            get() {
                return desc.get.call(el);
            },
            set(nextVal) {
                desc.set.call(el, nextVal);
                if (!internalGuard) {
                    internalGuard = true;
                    try {
                        onChange(nextVal);
                    } finally {
                        internalGuard = false;
                    }
                }
            },
        });
    } catch {
        // Fallback silently if property cannot be redefined
    }
}

function closeActivePopover(returnFocus = false) {
    if (!activeInstance) return;
    const inst = activeInstance;
    activeInstance = null;
    inst.close(returnFocus);
}

function positionPanel(triggerEl, panelEl, desiredMinWidth = 220, desiredMaxWidth = 380) {
    const rect = triggerEl.getBoundingClientRect();
    const margin = 8;
    const vw = window.innerWidth;
    const vh = window.innerHeight;

    panelEl.style.visibility = 'hidden';
    panelEl.style.display = 'flex';
    panelEl.style.minWidth = `${Math.min(vw - margin * 2, Math.max(rect.width, desiredMinWidth))}px`;
    panelEl.style.maxWidth = `${Math.min(vw - margin * 2, desiredMaxWidth)}px`;

    const measured = panelEl.getBoundingClientRect();
    const panelW = measured.width;
    const panelH = measured.height;

    const spaceBelow = vh - rect.bottom - margin;
    const spaceAbove = rect.top - margin;

    let top = rect.bottom + 6;
    if (spaceBelow < panelH && spaceAbove > spaceBelow) {
        top = Math.max(margin, rect.top - panelH - 6);
    } else if (top + panelH > vh - margin) {
        top = Math.max(margin, vh - panelH - margin);
    }

    let left = rect.left;
    if (left + panelW > vw - margin) {
        left = Math.max(margin, rect.right - panelW);
    }
    left = Math.max(margin, Math.min(left, vw - panelW - margin));

    panelEl.style.left = `${Math.round(left)}px`;
    panelEl.style.top = `${Math.round(top)}px`;
    panelEl.style.visibility = 'visible';
}

/* ============================================================================
 * 1. CUSTOM SELECT DROPDOWN
 * ============================================================================ */
class CustomSelect {
    constructor(selectEl) {
        this.el = selectEl;
        this.isOpen = false;
        this.panel = null;
        this.searchInput = null;
        this.focusedOptionIndex = -1;
        this.typeaheadBuffer = '';
        this.typeaheadTimer = null;

        this.build();
        this.bindNativeHooks();
        this.sync();
    }

    build() {
        const isAuto = this.el.classList.contains('!w-auto')
            || this.el.classList.contains('w-auto')
            || this.el.classList.contains('list-status-select');
        const isStatusSelect = this.el.classList.contains('list-status-select');
        const widthClasses = extractWidthUtilityClasses(this.el);

        this.wrapper = document.createElement('div');
        this.wrapper.className = `crm-cselect-wrap ${isAuto ? 'crm-cselect-auto' : 'crm-cselect-full'} ${widthClasses}`.trim();

        this.trigger = document.createElement('button');
        this.trigger.type = 'button';
        this.trigger.className = `crm-cselect-trigger ${getSizeClass(this.el)} ${isStatusSelect ? 'crm-cselect-status-pill' : ''}`.trim();
        this.trigger.setAttribute('aria-haspopup', 'listbox');
        this.trigger.setAttribute('aria-expanded', 'false');
        const ariaLabel = this.el.getAttribute('aria-label');
        if (ariaLabel) {
            this.trigger.setAttribute('aria-label', ariaLabel);
        }

        this.labelSpan = document.createElement('span');
        this.labelSpan.className = 'crm-cselect-value';

        this.dotSpan = document.createElement('span');
        this.dotSpan.className = 'crm-cselect-dot hidden';

        this.chevronSpan = document.createElement('span');
        this.chevronSpan.className = 'crm-cselect-chevron';
        this.chevronSpan.innerHTML = getSvg('chevron-down', 'w-3.5 h-3.5');

        this.trigger.append(this.dotSpan, this.labelSpan, this.chevronSpan);

        // Wrap native <select> safely so FormData, id selectors, and HTML5 validation work cleanly
        this.el.parentNode.insertBefore(this.wrapper, this.el);
        this.wrapper.appendChild(this.trigger);
        this.wrapper.appendChild(this.el);

        this.el.classList.add('crm-native-control-hidden');
        this.el.dataset.crmEnhanced = '1';

        this.trigger.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            if (this.el.disabled) return;
            if (this.isOpen) {
                closeActivePopover(true);
            } else {
                this.open();
            }
        });

        this.trigger.addEventListener('keydown', (e) => {
            if (this.el.disabled) return;
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === ' ' || e.key === 'Enter') {
                e.preventDefault();
                if (!this.isOpen) {
                    this.open();
                } else if (e.key === 'ArrowDown') {
                    this.moveFocus(1);
                } else if (e.key === 'ArrowUp') {
                    this.moveFocus(-1);
                }
            } else if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
                this.handleClosedTypeahead(e.key);
            }
        });

        // HTML5 validation styling fallback
        this.el.addEventListener('invalid', () => {
            this.trigger.classList.add('crm-ctrl-invalid');
            this.trigger.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        });
    }

    bindNativeHooks() {
        const scheduleSync = () => {
            if (pendingSync.has(this.el)) return;
            pendingSync.add(this.el);
            queueMicrotask(() => {
                pendingSync.delete(this.el);
                this.sync();
            });
        };

        overrideNativeProp(this.el, HTMLSelectElement.prototype, 'value', scheduleSync);
        overrideNativeProp(this.el, HTMLSelectElement.prototype, 'selectedIndex', scheduleSync);
        overrideNativeProp(this.el, HTMLSelectElement.prototype, 'disabled', scheduleSync);

        this.el.addEventListener('change', () => {
            this.trigger.classList.remove('crm-ctrl-invalid');
            this.sync();
        });

        const form = this.el.form;
        if (form) {
            form.addEventListener('reset', () => setTimeout(() => this.sync(), 0));
        }

        this.observer = new MutationObserver(() => scheduleSync());
        this.observer.observe(this.el, {
            childList: true,
            subtree: true,
            characterData: true,
            attributes: true,
            attributeFilter: ['disabled', 'class', 'selected'],
        });
    }

    sync() {
        const selectedOpt = this.el.selectedOptions?.[0] || this.el.options?.[this.el.selectedIndex] || this.el.options?.[0];
        const text = selectedOpt ? selectedOpt.textContent.trim() : 'Select...';
        const isPlaceholder = selectedOpt && selectedOpt.value === '';

        this.labelSpan.textContent = text;
        this.trigger.classList.toggle('crm-cselect-placeholder', Boolean(isPlaceholder));
        this.trigger.disabled = Boolean(this.el.disabled);
        this.trigger.classList.toggle('crm-ctrl-disabled', Boolean(this.el.disabled));

        // Status pill sync (Calling Board .list-status-select)
        if (this.el.classList.contains('list-status-select')) {
            const colorKey = selectedOpt?.dataset?.color || '';
            const dotHex = STATUS_DOT_COLORS[colorKey];
            if (dotHex) {
                this.dotSpan.classList.remove('hidden');
                this.dotSpan.style.backgroundColor = dotHex;
            } else {
                this.dotSpan.classList.add('hidden');
            }
            const statusClasses = Array.from(this.el.classList).filter((c) =>
                /^(bg|text|border|dark:bg|dark:text|dark:border)-/.test(c)
            );
            Array.from(this.trigger.classList).forEach((c) => {
                if (/^(bg|text|border|dark:bg|dark:text|dark:border)-/.test(c)) {
                    this.trigger.classList.remove(c);
                }
            });
            statusClasses.forEach((c) => this.trigger.classList.add(c));
        }

        if (this.isOpen) {
            this.renderOptions(this.searchInput ? this.searchInput.value : '');
        }
    }

    handleClosedTypeahead(char) {
        this.typeaheadBuffer += char.toLowerCase();
        clearTimeout(this.typeaheadTimer);
        this.typeaheadTimer = setTimeout(() => {
            this.typeaheadBuffer = '';
        }, 600);

        const opts = Array.from(this.el.options).filter((o) => !o.disabled);
        const match = opts.find((o) => o.textContent.trim().toLowerCase().startsWith(this.typeaheadBuffer));
        if (match && this.el.value !== match.value) {
            this.selectValue(match.value);
        }
    }

    open() {
        closeActivePopover(false);
        activeInstance = this;
        lastOpenTimestamp = Date.now();
        this.isOpen = true;
        this.wrapper.classList.add('is-open');
        this.trigger.setAttribute('aria-expanded', 'true');

        const portal = ensurePortal();
        this.panel = document.createElement('div');
        this.panel.className = 'crm-popover-panel crm-cselect-panel';
        this.panel.setAttribute('role', 'listbox');
        this.panel.addEventListener('pointerdown', (e) => e.stopPropagation());
        this.panel.addEventListener('click', (e) => e.stopPropagation());

        const totalOptions = this.el.options ? this.el.options.length : 0;
        if (totalOptions >= 9) {
            const searchWrap = document.createElement('div');
            searchWrap.className = 'crm-cselect-search-wrap';
            searchWrap.innerHTML = `<span class="crm-cselect-search-icon">${getSvg('search', 'w-3.5 h-3.5')}</span>`;

            this.searchInput = document.createElement('input');
            this.searchInput.type = 'text';
            this.searchInput.className = 'crm-cselect-search-input';
            this.searchInput.placeholder = 'Search options...';
            this.searchInput.setAttribute('aria-label', 'Filter options');
            this.searchInput.addEventListener('input', () => {
                this.renderOptions(this.searchInput.value);
            });
            this.searchInput.addEventListener('keydown', (e) => this.handleMenuKeydown(e));

            searchWrap.appendChild(this.searchInput);
            this.panel.appendChild(searchWrap);
        } else {
            this.searchInput = null;
        }

        this.optionsContainer = document.createElement('div');
        this.optionsContainer.className = 'crm-cselect-options';
        this.optionsContainer.addEventListener('keydown', (e) => this.handleMenuKeydown(e));
        this.panel.appendChild(this.optionsContainer);

        this.renderOptions('');
        portal.appendChild(this.panel);

        const maxW = this.el.id.includes('timezone') ? 400 : 380;
        positionPanel(this.trigger, this.panel, 210, maxW);

        requestAnimationFrame(() => {
            this.panel?.classList.add('is-visible');
            const selectedBtn = this.optionsContainer?.querySelector('[aria-selected="true"]');
            if (selectedBtn) {
                selectedBtn.scrollIntoView({ block: 'nearest' });
            }
            if (this.searchInput) {
                this.searchInput.focus({ preventScroll: true });
            } else {
                const buttons = this.getOptionButtons();
                const selIdx = buttons.findIndex((b) => b.getAttribute('aria-selected') === 'true');
                this.setFocusIndex(selIdx >= 0 ? selIdx : 0, false);
            }
        });
    }

    renderOptions(filterText = '') {
        if (!this.optionsContainer) return;
        const query = filterText.trim().toLowerCase();
        const currentValue = this.el.value;
        this.optionsContainer.innerHTML = '';

        const appendOptionButton = (opt) => {
            const label = opt.textContent.trim();
            if (query && !label.toLowerCase().includes(query) && !opt.value.toLowerCase().includes(query)) {
                return null;
            }
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'crm-cselect-option';
            btn.setAttribute('role', 'option');
            btn.dataset.value = opt.value;
            const isSelected = opt.value === currentValue;
            btn.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            if (opt.disabled) {
                btn.disabled = true;
                btn.classList.add('is-disabled');
            }
            if (isSelected) btn.classList.add('is-selected');
            if (opt.value === '' && !isSelected) btn.classList.add('is-reset-opt');

            const dotColor = STATUS_DOT_COLORS[opt.dataset?.color || ''];
            const dotHtml = dotColor
                ? `<span class="crm-cselect-opt-dot" style="background-color: ${dotColor};"></span>`
                : '';

            btn.innerHTML = `
                <span class="crm-cselect-opt-main">
                    ${dotHtml}
                    <span class="crm-cselect-opt-text">${escapeHtml(label)}</span>
                </span>
                <span class="crm-cselect-opt-check">${isSelected ? getSvg('check', 'w-3.5 h-3.5') : ''}</span>
            `;

            if (!opt.disabled) {
                btn.addEventListener('click', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    this.selectValue(opt.value);
                    closeActivePopover(true);
                });
            }
            return btn;
        };

        let renderedCount = 0;
        Array.from(this.el.children).forEach((child) => {
            if (child.tagName === 'OPTGROUP') {
                const groupButtons = Array.from(child.children)
                    .filter((o) => o.tagName === 'OPTION')
                    .map((o) => appendOptionButton(o))
                    .filter(Boolean);
                if (groupButtons.length > 0) {
                    const groupLabel = document.createElement('div');
                    groupLabel.className = 'crm-cselect-optgroup';
                    groupLabel.textContent = child.getAttribute('label') || '';
                    this.optionsContainer.appendChild(groupLabel);
                    groupButtons.forEach((b) => {
                        this.optionsContainer.appendChild(b);
                        renderedCount++;
                    });
                }
            } else if (child.tagName === 'OPTION') {
                const btn = appendOptionButton(child);
                if (btn) {
                    this.optionsContainer.appendChild(btn);
                    renderedCount++;
                }
            }
        });

        if (renderedCount === 0) {
            const empty = document.createElement('div');
            empty.className = 'crm-cselect-empty';
            empty.textContent = 'No matching options found';
            this.optionsContainer.appendChild(empty);
        }

        this.focusedOptionIndex = -1;
    }

    getOptionButtons() {
        return Array.from(this.optionsContainer?.querySelectorAll('.crm-cselect-option:not(.is-disabled)') || []);
    }

    setFocusIndex(idx, focusDom = true) {
        const buttons = this.getOptionButtons();
        buttons.forEach((b) => b.classList.remove('is-focused'));
        if (!buttons.length) {
            this.focusedOptionIndex = -1;
            return;
        }
        const bounded = ((idx % buttons.length) + buttons.length) % buttons.length;
        this.focusedOptionIndex = bounded;
        const target = buttons[bounded];
        target.classList.add('is-focused');
        target.scrollIntoView({ block: 'nearest' });
        if (focusDom) target.focus({ preventScroll: true });
    }

    moveFocus(delta) {
        const next = this.focusedOptionIndex < 0 ? 0 : this.focusedOptionIndex + delta;
        this.setFocusIndex(next, !this.searchInput);
    }

    handleMenuKeydown(e) {
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            this.moveFocus(1);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            this.moveFocus(-1);
        } else if (e.key === 'Home') {
            e.preventDefault();
            this.setFocusIndex(0, !this.searchInput);
        } else if (e.key === 'End') {
            e.preventDefault();
            const len = this.getOptionButtons().length;
            this.setFocusIndex(len - 1, !this.searchInput);
        } else if (e.key === 'Enter') {
            const buttons = this.getOptionButtons();
            const target = this.focusedOptionIndex >= 0 ? buttons[this.focusedOptionIndex] : buttons[0];
            if (target) {
                e.preventDefault();
                this.selectValue(target.dataset.value);
                closeActivePopover(true);
            }
        } else if (e.key === 'Escape') {
            e.preventDefault();
            closeActivePopover(true);
        } else if (e.key === 'Tab') {
            closeActivePopover(false);
        }
    }

    selectValue(val) {
        const changed = this.el.value !== val;
        this.el.value = val;
        this.sync();
        if (changed) {
            this.el.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    close(returnFocus = false) {
        this.isOpen = false;
        this.wrapper.classList.remove('is-open');
        this.trigger.setAttribute('aria-expanded', 'false');
        if (this.panel) {
            this.panel.remove();
            this.panel = null;
        }
        if (returnFocus) {
            this.trigger.focus({ preventScroll: true });
        }
    }
}

/* ============================================================================
 * 2. CUSTOM DATE / TIME / DATETIME-LOCAL PICKER
 * ============================================================================ */
function parseIsoDate(str) {
    if (!str || !/^\d{4}-\d{2}-\d{2}$/.test(str)) return null;
    const [y, m, d] = str.split('-').map(Number);
    return new Date(y, m - 1, d);
}

function formatIsoDate(date) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function parseTime24(str) {
    if (!str || !/^\d{2}:\d{2}/.test(str)) return null;
    const [h, m] = str.slice(0, 5).split(':').map(Number);
    if (isNaN(h) || isNaN(m)) return null;
    return { hour24: h, minute: m };
}

function toDisplayTime(hour24, minute) {
    const ampm = hour24 >= 12 ? 'PM' : 'AM';
    let h12 = hour24 % 12;
    if (h12 === 0) h12 = 12;
    return `${String(h12).padStart(2, '0')}:${String(minute).padStart(2, '0')} ${ampm}`;
}

class CustomDateTimePicker {
    constructor(inputEl) {
        this.el = inputEl;
        this.mode = inputEl.type; // 'date' | 'time' | 'datetime-local'
        this.isOpen = false;
        this.panel = null;
        this.calendarMode = 'days'; // 'days' | 'months'
        this.viewYear = new Date().getFullYear();
        this.viewMonth = new Date().getMonth();
        this.draftDate = '';
        this.draftHour24 = 10;
        this.draftMinute = 0;

        this.build();
        this.bindNativeHooks();
        this.sync();
    }

    build() {
        const isAuto = this.el.classList.contains('!w-auto') || this.el.classList.contains('w-auto');
        this.wrapper = document.createElement('div');
        this.wrapper.className = `crm-cselect-wrap crm-picker-wrap ${isAuto ? 'crm-cselect-auto' : 'crm-cselect-full'} crm-picker-${this.mode}`;

        this.trigger = document.createElement('button');
        this.trigger.type = 'button';
        this.trigger.className = `crm-cselect-trigger crm-picker-trigger ${getSizeClass(this.el)}`;
        this.trigger.setAttribute('aria-haspopup', 'dialog');
        this.trigger.setAttribute('aria-expanded', 'false');
        const labelText = this.el.getAttribute('aria-label') || this.el.getAttribute('title');
        if (labelText) this.trigger.setAttribute('aria-label', labelText);

        this.valueSpan = document.createElement('span');
        this.valueSpan.className = 'crm-cselect-value crm-picker-value';

        this.actionsSpan = document.createElement('span');
        this.actionsSpan.className = 'crm-picker-trigger-icons';

        this.clearBtn = document.createElement('span');
        this.clearBtn.className = 'crm-picker-clear hidden';
        this.clearBtn.setAttribute('role', 'button');
        this.clearBtn.setAttribute('tabindex', '-1');
        this.clearBtn.setAttribute('title', 'Clear value');
        this.clearBtn.setAttribute('aria-label', 'Clear date or time');
        this.clearBtn.innerHTML = getSvg('x', 'w-3 h-3');
        this.clearBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            if (this.el.disabled) return;
            this.applyValue('');
        });

        this.iconSpan = document.createElement('span');
        this.iconSpan.className = 'crm-picker-icon';
        this.iconSpan.innerHTML = getSvg(this.mode === 'time' ? 'clock' : 'calendar', 'w-3.5 h-3.5');

        this.actionsSpan.append(this.clearBtn, this.iconSpan);
        this.trigger.append(this.valueSpan, this.actionsSpan);

        this.el.parentNode.insertBefore(this.wrapper, this.el);
        this.wrapper.appendChild(this.trigger);
        this.wrapper.appendChild(this.el);

        this.el.classList.add('crm-native-control-hidden');
        this.el.dataset.crmEnhanced = '1';

        this.trigger.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            if (this.el.disabled) return;
            if (this.isOpen) {
                closeActivePopover(true);
            } else {
                this.open();
            }
        });

        this.trigger.addEventListener('keydown', (e) => {
            if (this.el.disabled) return;
            if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') {
                e.preventDefault();
                if (!this.isOpen) this.open();
            } else if ((e.key === 'Backspace' || e.key === 'Delete') && !this.el.required && this.el.value) {
                e.preventDefault();
                this.applyValue('');
            }
        });

        this.el.addEventListener('invalid', () => {
            this.trigger.classList.add('crm-ctrl-invalid');
            this.trigger.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        });
    }

    bindNativeHooks() {
        const scheduleSync = () => {
            if (pendingSync.has(this.el)) return;
            pendingSync.add(this.el);
            queueMicrotask(() => {
                pendingSync.delete(this.el);
                this.sync();
            });
        };

        overrideNativeProp(this.el, HTMLInputElement.prototype, 'value', scheduleSync);
        overrideNativeProp(this.el, HTMLInputElement.prototype, 'disabled', scheduleSync);

        this.el.addEventListener('change', () => {
            this.trigger.classList.remove('crm-ctrl-invalid');
            this.sync();
        });

        const form = this.el.form;
        if (form) {
            form.addEventListener('reset', () => setTimeout(() => this.sync(), 0));
        }

        this.observer = new MutationObserver(() => scheduleSync());
        this.observer.observe(this.el, {
            attributes: true,
            attributeFilter: ['disabled', 'min', 'max', 'required'],
        });
    }

    sync() {
        const raw = (this.el.value || '').trim();
        let display = '';

        if (this.mode === 'date') {
            const d = parseIsoDate(raw);
            display = d ? `${MONTHS_SHORT[d.getMonth()]} ${String(d.getDate()).padStart(2, '0')}, ${d.getFullYear()}` : '';
        } else if (this.mode === 'time') {
            const t = parseTime24(raw);
            display = t ? toDisplayTime(t.hour24, t.minute) : '';
        } else {
            const [dStr, tStr] = raw.split('T');
            const d = parseIsoDate(dStr);
            const t = parseTime24(tStr);
            if (d) {
                display = `${MONTHS_SHORT[d.getMonth()]} ${String(d.getDate()).padStart(2, '0')}, ${d.getFullYear()}`;
                if (t) display += ` · ${toDisplayTime(t.hour24, t.minute)}`;
            }
        }

        const placeholder = this.mode === 'time'
            ? 'Select time'
            : (this.mode === 'datetime-local' ? 'Select date & time' : 'Select date');

        this.valueSpan.textContent = display || placeholder;
        this.trigger.classList.toggle('crm-cselect-placeholder', !display);
        this.trigger.disabled = Boolean(this.el.disabled);
        this.trigger.classList.toggle('crm-ctrl-disabled', Boolean(this.el.disabled));

        const showClear = Boolean(raw) && !this.el.required && !this.el.disabled;
        this.clearBtn.classList.toggle('hidden', !showClear);
        this.clearBtn.hidden = !showClear;
    }

    initDraftFromValue() {
        const now = new Date();
        const raw = (this.el.value || '').trim();

        if (this.mode === 'date') {
            const d = parseIsoDate(raw) || parseIsoDate(this.el.min) || now;
            this.draftDate = raw || '';
            this.viewYear = d.getFullYear();
            this.viewMonth = d.getMonth();
        } else if (this.mode === 'time') {
            const t = parseTime24(raw) || { hour24: 10, minute: 0 };
            this.draftHour24 = t.hour24;
            this.draftMinute = t.minute;
        } else {
            const [dStr, tStr] = raw.split('T');
            const d = parseIsoDate(dStr) || now;
            const t = parseTime24(tStr) || { hour24: 10, minute: 0 };
            this.draftDate = dStr || formatIsoDate(now);
            this.draftHour24 = t.hour24;
            this.draftMinute = t.minute;
            this.viewYear = d.getFullYear();
            this.viewMonth = d.getMonth();
        }
        this.calendarMode = 'days';
    }

    open() {
        closeActivePopover(false);
        activeInstance = this;
        lastOpenTimestamp = Date.now();
        this.isOpen = true;
        this.wrapper.classList.add('is-open');
        this.trigger.setAttribute('aria-expanded', 'true');
        this.initDraftFromValue();

        const portal = ensurePortal();
        this.panel = document.createElement('div');
        this.panel.className = `crm-popover-panel crm-picker-panel crm-picker-panel-${this.mode}`;
        this.panel.setAttribute('role', 'dialog');
        this.panel.addEventListener('pointerdown', (e) => e.stopPropagation());
        this.panel.addEventListener('click', (e) => e.stopPropagation());
        this.panel.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                closeActivePopover(true);
            }
        });

        this.renderPanel();
        portal.appendChild(this.panel);

        const minW = this.mode === 'datetime-local' ? 495 : (this.mode === 'time' ? 278 : 286);
        const maxW = this.mode === 'datetime-local' ? 540 : 320;
        positionPanel(this.trigger, this.panel, minW, maxW);

        requestAnimationFrame(() => {
            this.panel?.classList.add('is-visible');
            this.scrollTimeColumns();
        });
    }

    renderPanel() {
        if (!this.panel) return;
        this.panel.innerHTML = '';

        const body = document.createElement('div');
        body.className = this.mode === 'datetime-local'
            ? 'crm-picker-split-body'
            : 'crm-picker-single-body';

        if (this.mode === 'date' || this.mode === 'datetime-local') {
            body.appendChild(this.buildCalendarSection());
        }
        if (this.mode === 'time' || this.mode === 'datetime-local') {
            body.appendChild(this.buildTimeSection());
        }

        this.panel.appendChild(body);
        this.panel.appendChild(this.buildFooter());
    }

    buildCalendarSection() {
        const sec = document.createElement('div');
        sec.className = 'crm-cal-sec';

        // Header
        const header = document.createElement('div');
        header.className = 'crm-cal-header';

        const prevBtn = document.createElement('button');
        prevBtn.type = 'button';
        prevBtn.className = 'crm-cal-nav-btn';
        prevBtn.setAttribute('aria-label', this.calendarMode === 'months' ? 'Previous year' : 'Previous month');
        prevBtn.innerHTML = getSvg('chevron-left', 'w-4 h-4');
        prevBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            if (this.calendarMode === 'months') {
                this.viewYear--;
            } else {
                this.viewMonth--;
                if (this.viewMonth < 0) {
                    this.viewMonth = 11;
                    this.viewYear--;
                }
            }
            this.renderPanel();
        });

        const titleBtn = document.createElement('button');
        titleBtn.type = 'button';
        titleBtn.className = 'crm-cal-title-btn';
        titleBtn.textContent = this.calendarMode === 'months'
            ? String(this.viewYear)
            : `${MONTHS[this.viewMonth]} ${this.viewYear}`;
        titleBtn.title = this.calendarMode === 'months' ? 'Back to calendar days' : 'Choose month';
        titleBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            this.calendarMode = this.calendarMode === 'months' ? 'days' : 'months';
            this.renderPanel();
        });

        const nextBtn = document.createElement('button');
        nextBtn.type = 'button';
        nextBtn.className = 'crm-cal-nav-btn';
        nextBtn.setAttribute('aria-label', this.calendarMode === 'months' ? 'Next year' : 'Next month');
        nextBtn.innerHTML = getSvg('chevron-right', 'w-4 h-4');
        nextBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            if (this.calendarMode === 'months') {
                this.viewYear++;
            } else {
                this.viewMonth++;
                if (this.viewMonth > 11) {
                    this.viewMonth = 0;
                    this.viewYear++;
                }
            }
            this.renderPanel();
        });

        header.append(prevBtn, titleBtn, nextBtn);
        sec.appendChild(header);

        if (this.calendarMode === 'months') {
            const monthsGrid = document.createElement('div');
            monthsGrid.className = 'crm-cal-months-grid';
            MONTHS_SHORT.forEach((mLabel, mIdx) => {
                const mBtn = document.createElement('button');
                mBtn.type = 'button';
                mBtn.className = `crm-cal-month-btn ${mIdx === this.viewMonth ? 'is-selected' : ''}`;
                mBtn.textContent = mLabel;
                mBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    this.viewMonth = mIdx;
                    this.calendarMode = 'days';
                    this.renderPanel();
                });
                monthsGrid.appendChild(mBtn);
            });
            sec.appendChild(monthsGrid);
            return sec;
        }

        // Weekday row
        const weekdaysRow = document.createElement('div');
        weekdaysRow.className = 'crm-cal-weekdays';
        WEEKDAYS_SHORT.forEach((wd) => {
            const span = document.createElement('span');
            span.textContent = wd;
            weekdaysRow.appendChild(span);
        });
        sec.appendChild(weekdaysRow);

        // Day Grid (6 weeks x 7 days)
        const grid = document.createElement('div');
        grid.className = 'crm-cal-days-grid';

        const firstOfMonth = new Date(this.viewYear, this.viewMonth, 1);
        const startOffset = firstOfMonth.getDay();
        const todayStr = formatIsoDate(new Date());
        const minStr = (this.el.min || '').slice(0, 10);
        const maxStr = (this.el.max || '').slice(0, 10);

        for (let i = 0; i < 42; i++) {
            const cellDate = new Date(this.viewYear, this.viewMonth, i - startOffset + 1);
            const iso = formatIsoDate(cellDate);
            const isOutside = cellDate.getMonth() !== this.viewMonth;
            const isDisabled = (minStr && iso < minStr) || (maxStr && iso > maxStr);
            const isSelected = this.draftDate === iso;
            const isToday = iso === todayStr;

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = [
                'crm-cal-day',
                isOutside ? 'is-outside' : '',
                isSelected ? 'is-selected' : '',
                isToday ? 'is-today' : '',
            ].filter(Boolean).join(' ');
            btn.textContent = String(cellDate.getDate());
            btn.disabled = Boolean(isDisabled);

            if (!isDisabled) {
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    this.draftDate = iso;
                    this.viewYear = cellDate.getFullYear();
                    this.viewMonth = cellDate.getMonth();
                    if (this.mode === 'date') {
                        this.applyValue(iso);
                        closeActivePopover(true);
                    } else {
                        this.commitDraftDateTime(false);
                        this.renderPanel();
                        this.scrollTimeColumns();
                    }
                });
            }
            grid.appendChild(btn);
        }

        sec.appendChild(grid);
        return sec;
    }

    buildTimeSection() {
        const sec = document.createElement('div');
        sec.className = 'crm-time-sec';

        const isPm = this.draftHour24 >= 12;
        const h12 = (this.draftHour24 % 12) === 0 ? 12 : (this.draftHour24 % 12);

        // Live Header + AM/PM Toggle
        const top = document.createElement('div');
        top.className = 'crm-time-header';
        top.innerHTML = `<span class="crm-time-readout">${escapeHtml(toDisplayTime(this.draftHour24, this.draftMinute))}</span>`;

        const ampmWrap = document.createElement('div');
        ampmWrap.className = 'crm-time-ampm';
        ['AM', 'PM'].forEach((period) => {
            const b = document.createElement('button');
            b.type = 'button';
            const active = (period === 'PM') === isPm;
            b.className = `crm-time-ampm-btn ${active ? 'is-active' : ''}`;
            b.textContent = period;
            b.addEventListener('click', (e) => {
                e.stopPropagation();
                if (period === 'AM' && this.draftHour24 >= 12) {
                    this.draftHour24 -= 12;
                } else if (period === 'PM' && this.draftHour24 < 12) {
                    this.draftHour24 += 12;
                }
                this.commitDraftDateTime(false);
                this.renderPanel();
                this.scrollTimeColumns();
            });
            ampmWrap.appendChild(b);
        });
        top.appendChild(ampmWrap);
        sec.appendChild(top);

        // Quick business slot pills
        const presets = [
            ['09:00', '9 AM'],
            ['10:00', '10 AM'],
            ['11:30', '11:30'],
            ['14:00', '2 PM'],
            ['16:00', '4 PM'],
        ];
        const presetBar = document.createElement('div');
        presetBar.className = 'crm-time-presets';
        presets.forEach(([isoTime, label]) => {
            const t = parseTime24(isoTime);
            const active = this.draftHour24 === t.hour24 && this.draftMinute === t.minute;
            const pb = document.createElement('button');
            pb.type = 'button';
            pb.className = `crm-time-preset-btn ${active ? 'is-active' : ''}`;
            pb.textContent = label;
            pb.addEventListener('click', (e) => {
                e.stopPropagation();
                this.draftHour24 = t.hour24;
                this.draftMinute = t.minute;
                this.commitDraftDateTime(false);
                this.renderPanel();
                this.scrollTimeColumns();
            });
            presetBar.appendChild(pb);
        });
        sec.appendChild(presetBar);

        // Scrollable Hours (01-12) + Minutes (00-59) columns
        const cols = document.createElement('div');
        cols.className = 'crm-time-columns';

        const hourCol = document.createElement('div');
        hourCol.className = 'crm-time-col';
        hourCol.dataset.col = 'hour';
        const hourHead = document.createElement('div');
        hourHead.className = 'crm-time-col-head';
        hourHead.textContent = 'Hr';
        hourCol.appendChild(hourHead);

        const hourNums = [12, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11];
        hourNums.forEach((hr) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = `crm-time-cell ${hr === h12 ? 'is-selected' : ''}`;
            btn.textContent = String(hr).padStart(2, '0');
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const pm = this.draftHour24 >= 12;
                this.draftHour24 = pm ? (hr === 12 ? 12 : hr + 12) : (hr === 12 ? 0 : hr);
                this.commitDraftDateTime(false);
                this.renderPanel();
                this.scrollTimeColumns();
            });
            hourCol.appendChild(btn);
        });

        const minCol = document.createElement('div');
        minCol.className = 'crm-time-col';
        minCol.dataset.col = 'minute';
        const minHead = document.createElement('div');
        minHead.className = 'crm-time-col-head';
        minHead.textContent = 'Min';
        minCol.appendChild(minHead);

        for (let m = 0; m < 60; m += 5) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = `crm-time-cell ${m === this.draftMinute ? 'is-selected' : ''}`;
            btn.textContent = String(m).padStart(2, '0');
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                this.draftMinute = m;
                this.commitDraftDateTime(false);
                this.renderPanel();
                this.scrollTimeColumns();
            });
            minCol.appendChild(btn);
        }
        // If current value has a non-5-multiple minute, keep it visible & highlighted cleanly
        if (this.draftMinute % 5 !== 0) {
            const exactBtn = document.createElement('button');
            exactBtn.type = 'button';
            exactBtn.className = 'crm-time-cell is-selected';
            exactBtn.textContent = String(this.draftMinute).padStart(2, '0');
            minCol.appendChild(exactBtn);
        }

        cols.append(hourCol, minCol);
        sec.appendChild(cols);
        return sec;
    }

    buildFooter() {
        const footer = document.createElement('div');
        footer.className = 'crm-picker-footer';

        const left = document.createElement('div');
        left.className = 'flex items-center gap-1.5';

        const todayBtn = document.createElement('button');
        todayBtn.type = 'button';
        todayBtn.className = 'crm-picker-foot-link';
        todayBtn.textContent = this.mode === 'time' ? 'Now' : 'Today';
        todayBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            const now = new Date();
            const todayIso = formatIsoDate(now);
            const minStr = (this.el.min || '').slice(0, 10);
            const maxStr = (this.el.max || '').slice(0, 10);

            if (this.mode === 'date') {
                const chosen = (minStr && todayIso < minStr) ? minStr : ((maxStr && todayIso > maxStr) ? maxStr : todayIso);
                this.applyValue(chosen);
                closeActivePopover(true);
            } else if (this.mode === 'time') {
                this.draftHour24 = now.getHours();
                this.draftMinute = now.getMinutes();
                this.commitDraftDateTime(false);
                this.renderPanel();
                this.scrollTimeColumns();
            } else {
                this.draftDate = (minStr && todayIso < minStr) ? minStr : todayIso;
                this.draftHour24 = now.getHours();
                this.draftMinute = now.getMinutes();
                this.viewYear = now.getFullYear();
                this.viewMonth = now.getMonth();
                this.commitDraftDateTime(false);
                this.renderPanel();
                this.scrollTimeColumns();
            }
        });
        left.appendChild(todayBtn);

        if (!this.el.required) {
            const clrBtn = document.createElement('button');
            clrBtn.type = 'button';
            clrBtn.className = 'crm-picker-foot-link is-danger';
            clrBtn.textContent = 'Clear';
            clrBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                this.applyValue('');
                closeActivePopover(true);
            });
            left.appendChild(clrBtn);
        }

        const right = document.createElement('div');
        if (this.mode !== 'date') {
            const doneBtn = document.createElement('button');
            doneBtn.type = 'button';
            doneBtn.className = 'crm-picker-done-btn';
            doneBtn.textContent = 'Done';
            doneBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                this.commitDraftDateTime(true);
            });
            right.appendChild(doneBtn);
        }

        footer.append(left, right);
        return footer;
    }

    scrollTimeColumns() {
        if (!this.panel) return;
        this.panel.querySelectorAll('.crm-time-col').forEach((col) => {
            const sel = col.querySelector('.crm-time-cell.is-selected');
            if (sel) {
                col.scrollTop = Math.max(0, sel.offsetTop - col.clientHeight / 2 + sel.offsetHeight / 2);
            }
        });
    }

    commitDraftDateTime(shouldClose = false) {
        const hh = String(this.draftHour24).padStart(2, '0');
        const mm = String(this.draftMinute).padStart(2, '0');
        if (this.mode === 'time') {
            this.applyValue(`${hh}:${mm}`);
        } else {
            const datePart = this.draftDate || formatIsoDate(new Date());
            this.applyValue(`${datePart}T${hh}:${mm}`);
        }
        if (shouldClose) {
            closeActivePopover(true);
        }
    }

    applyValue(val) {
        const changed = this.el.value !== val;
        this.el.value = val;
        this.sync();
        if (changed) {
            this.el.dispatchEvent(new Event('input', { bubbles: true }));
            this.el.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    close(returnFocus = false) {
        this.isOpen = false;
        this.wrapper.classList.remove('is-open');
        this.trigger.setAttribute('aria-expanded', 'false');
        if (this.panel) {
            this.panel.remove();
            this.panel = null;
        }
        if (returnFocus) {
            this.trigger.focus({ preventScroll: true });
        }
    }
}

/* ============================================================================
 * 3. BOOTSTRAP, GLOBAL EVENTS & MUTATION OBSERVER
 * ============================================================================ */
function enhanceControl(el) {
    if (!el || el.dataset.crmEnhanced === '1' || instances.has(el)) return;

    if (el.tagName === 'SELECT') {
        if (el.hasAttribute('data-native-select') || el.multiple || el.size > 1) return;
        instances.set(el, new CustomSelect(el));
    } else if (el.tagName === 'INPUT') {
        const t = el.getAttribute('type');
        if (!['date', 'time', 'datetime-local'].includes(t) || el.hasAttribute('data-native-picker')) return;
        instances.set(el, new CustomDateTimePicker(el));
    }
}

function scanAndEnhance(root = document) {
    if (!root || !root.querySelectorAll) return;
    root.querySelectorAll('select, input[type="date"], input[type="time"], input[type="datetime-local"]').forEach((el) => {
        enhanceControl(el);
    });
}

let globalsBound = false;

export function initCrmUiControls() {
    scanAndEnhance(document);

    if (globalsBound) return;
    globalsBound = true;

    // Close active floating popover when clicking outside
    document.addEventListener('pointerdown', (e) => {
        if (!activeInstance) return;
        const panel = activeInstance.panel;
        const wrap = activeInstance.wrapper;
        if (panel && panel.contains(e.target)) return;
        if (wrap && wrap.contains(e.target)) return;
        closeActivePopover(false);
    });

    // Global Escape / Resize handlers (capture so Escape closes popover before outer modals/drawers)
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && activeInstance) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
            closeActivePopover(true);
        }
    }, true);

    window.addEventListener('resize', () => {
        if (activeInstance) closeActivePopover(false);
    });

    // Redirect <label for="..."> clicks cleanly to our custom trigger
    document.addEventListener('click', (e) => {
        const label = e.target.closest('label[for]');
        if (!label) return;
        const targetId = label.getAttribute('for');
        const target = targetId ? document.getElementById(targetId) : null;
        if (!target) return;
        const inst = instances.get(target);
        if (inst && inst.trigger && !target.disabled) {
            e.preventDefault();
            inst.trigger.focus();
            inst.trigger.click();
        }
    });

    // Close floating popover if outer container scrolls (ignore tiny scroll events right as popover opens)
    document.addEventListener('scroll', (e) => {
        if (!activeInstance) return;
        if (Date.now() - lastOpenTimestamp < 180) return;
        if (activeInstance.panel && activeInstance.panel.contains(e.target)) return;
        closeActivePopover(false);
    }, true);

    // Watch dynamically added DOM subtrees (e.g. Calling Board, Integrations rows)
    const bodyObserver = new MutationObserver((mutations) => {
        for (const m of mutations) {
            for (const node of m.addedNodes) {
                if (node.nodeType !== Node.ELEMENT_NODE) continue;
                if (node.id === PORTAL_ID || node.closest?.(`#${PORTAL_ID}`)) continue;
                if (node.matches?.('select, input[type="date"], input[type="time"], input[type="datetime-local"]')) {
                    enhanceControl(node);
                } else {
                    scanAndEnhance(node);
                }
            }
        }
    });
    bodyObserver.observe(document.body, { childList: true, subtree: true });

    window.crmUiControls = {
        refresh: (root = document) => scanAndEnhance(root),
        syncAll: () => {
            document.querySelectorAll('select[data-crm-enhanced="1"], input[data-crm-enhanced="1"]').forEach((el) => {
                instances.get(el)?.sync();
            });
        },
        closeActive: () => closeActivePopover(false),
    };
}
