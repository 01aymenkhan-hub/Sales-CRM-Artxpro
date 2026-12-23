import './bootstrap';
import { createIcons, icons } from 'lucide';
import ApexCharts from 'apexcharts';
import { initCrmNotifications } from './notifications';
import { initCrmUiControls } from './ui-controls';

window.ApexCharts = ApexCharts;
window.crmCharts = [];

const prefersReducedMotion = () =>
    window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const isDarkMode = () => document.documentElement.classList.contains('dark');
const getActiveTheme = () => document.documentElement.getAttribute('data-theme') || (isDarkMode() ? 'dark' : 'light');

/**
 * Render all Lucide icons on page
 */
window.refreshIcons = () => {
    createIcons({ icons });
};

/**
 * Shared ApexCharts theme configuration (syncs dynamically across Light, Dark & Gamification themes)
 */
window.crmChartTheme = () => {
    const active = getActiveTheme();
    const dark = active === 'dark' || active === 'gamification';
    const isGam = active === 'gamification';
    return {
        themeName: active,
        mode: dark ? 'dark' : 'light',
        textColor: isGam ? '#96AAC4' : (dark ? '#94A3B8' : '#64748B'),
        gridColor: isGam ? 'rgba(148, 179, 219, 0.12)' : (dark ? '#1F2D49' : '#E2E8F0'),
        bg: 'transparent',
        palette: isGam
            ? ['#2563EB', '#F5C76B', '#60A5FA', '#10B981', '#F43F5E', '#38BDF8']
            : ['#365CF5', '#7C5CFC', '#13B8A6', '#F59E0B', '#F43F5E', '#0EA5E9'],
    };
};

/**
 * Register and render an ApexChart instance so theme toggle updates it live
 */
window.renderCrmChart = (selector, optionsBuilder) => {
    const el = typeof selector === 'string' ? document.querySelector(selector) : selector;
    if (!el || !window.ApexCharts) return null;

    const theme = window.crmChartTheme();
    const baseOpts = optionsBuilder(theme);
    baseOpts.chart = Object.assign(
        {
            fontFamily: 'Inter, sans-serif',
            background: 'transparent',
            toolbar: { show: false },
            animations: {
                enabled: !prefersReducedMotion(),
                speed: 650,
            },
        },
        baseOpts.chart || {}
    );

    if (!baseOpts.responsive) {
        baseOpts.responsive = [
            {
                breakpoint: 520,
                options: {
                    chart: {
                        height: Math.min(260, Number(baseOpts.chart?.height) || 260),
                    },
                    legend: {
                        position: 'bottom',
                        fontSize: '10px',
                    },
                },
            },
        ];
    }

    const chart = new ApexCharts(el, baseOpts);
    chart.render();
    window.crmCharts.push({ chart, optionsBuilder });
    return chart;
};

/**
 * Update all rendered charts when Light/Dark mode toggles
 */
window.syncChartsTheme = () => {
    const theme = window.crmChartTheme();
    window.crmCharts.forEach(({ chart, optionsBuilder }) => {
        try {
            const nextOpts = optionsBuilder(theme);
            chart.updateOptions({
                theme: { mode: theme.mode },
                ...(nextOpts.colors ? { colors: nextOpts.colors } : {}),
                grid: nextOpts.grid || { borderColor: theme.gridColor },
                xaxis: nextOpts.xaxis || {},
                yaxis: nextOpts.yaxis || {},
                legend: nextOpts.legend || { labels: { colors: theme.textColor } },
                tooltip: { theme: theme.mode },
            }, false, false);
        } catch (e) {
            // Safe ignore if chart was unmounted
        }
    });
};

/**
 * Subtle Number Count-Up Animation for KPI cards ([data-countup])
 */
function initCountUp() {
    const elements = document.querySelectorAll('[data-countup]');
    if (!elements.length) return;

    elements.forEach((el) => {
        const target = parseFloat(el.dataset.countup || '0');
        const prefix = el.dataset.prefix || '';
        const suffix = el.dataset.suffix || '';
        const decimals = parseInt(el.dataset.decimals || '0', 10);

        const formatVal = (val) => {
            const formatted = val.toLocaleString(undefined, {
                minimumFractionDigits: decimals,
                maximumFractionDigits: decimals,
            });
            return `${prefix}${formatted}${suffix}`;
        };

        if (prefersReducedMotion() || isNaN(target) || target === 0) {
            el.textContent = formatVal(isNaN(target) ? 0 : target);
            return;
        }

        const duration = 650;
        const startTime = performance.now();

        const step = (now) => {
            const progress = Math.min((now - startTime) / duration, 1);
            const eased = 1 - Math.pow(1 - progress, 3);
            el.textContent = formatVal(target * eased);
            if (progress < 1) {
                requestAnimationFrame(step);
            } else {
                el.textContent = formatVal(target);
            }
        };

        requestAnimationFrame(step);
    });
}

/**
 * Animate Target Progress Bars smoothly from 0% to data-progress-width
 */
function initProgressBars() {
    const bars = document.querySelectorAll('[data-progress-width]');
    bars.forEach((bar) => {
        const width = bar.dataset.progressWidth || '0%';
        if (prefersReducedMotion()) {
            bar.style.width = width;
        } else {
            bar.style.width = '0%';
            requestAnimationFrame(() => {
                setTimeout(() => {
                    bar.style.width = width;
                }, 80);
            });
        }
    });
}

/**
 * Accessible Modal Helpers
 */
window.crmModal = {
    open(id) {
        const modal = document.getElementById(id);
        if (!modal) return;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.style.overflow = 'hidden';
        window.refreshIcons();
    },
    close(id) {
        const modal = document.getElementById(id);
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.body.style.overflow = '';
    },
};

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        document.querySelectorAll('[data-crm-modal]:not(.hidden)').forEach((m) => {
            m.classList.add('hidden');
            m.classList.remove('flex');
            document.body.style.overflow = '';
        });
    }
});

/**
 * Mobile Sidebar Drawer Controls
 */
function initSidebarDrawer() {
    const sidebar = document.getElementById('crm-sidebar');
    const backdrop = document.getElementById('sidebar-backdrop');
    const openBtn = document.getElementById('mobile-menu-btn');
    const closeBtn = document.getElementById('mobile-sidebar-close');

    if (!sidebar) return;

    const open = () => {
        sidebar.classList.remove('translate-x-full');
        backdrop?.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    };

    const close = () => {
        sidebar.classList.add('translate-x-full');
        backdrop?.classList.add('hidden');
        document.body.style.overflow = '';
    };

    openBtn?.addEventListener('click', open);
    closeBtn?.addEventListener('click', close);
    backdrop?.addEventListener('click', close);

    sidebar.querySelectorAll('a.sidebar-link, a#crm-sidebar-footer-card').forEach((link) => {
        link.addEventListener('click', () => {
            if (window.innerWidth < 1024) close();
        });
    });

    window.addEventListener('resize', () => {
        if (window.innerWidth >= 1024) {
            backdrop?.classList.add('hidden');
            sidebar.classList.add('translate-x-full');
            document.body.style.overflow = '';
        }
    });
}

/**
 * Animate SVG Progress Rings smoothly ([data-ring-progress])
 */
function initProgressRings() {
    const rings = document.querySelectorAll('[data-ring-progress]');
    rings.forEach((circle) => {
        const pct = Math.max(0, Math.min(100, parseFloat(circle.dataset.ringProgress || '0')));
        const circumference = parseFloat(circle.dataset.ringCircumference || '0');
        if (!circumference) return;
        const targetOffset = circumference - (pct / 100) * circumference;

        if (prefersReducedMotion()) {
            circle.style.strokeDashoffset = String(targetOffset);
        } else {
            circle.style.strokeDashoffset = String(circumference);
            requestAnimationFrame(() => {
                setTimeout(() => {
                    circle.style.strokeDashoffset = String(targetOffset);
                }, 90);
            });
        }
    });
}

/**
 * 3-Theme Switcher (Light | Dark | Gamification)
 * Instant client-side DOM update preserving current page/filters/view state + DB/Session persistence + Live ApexCharts re-theme
 */
window.applyCrmTheme = (themeName, persistUrl = null) => {
    const allowed = ['light', 'dark', 'gamification'];
    const next = allowed.includes(themeName) ? themeName : 'light';
    const html = document.documentElement;
    html.setAttribute('data-theme', next);
    html.classList.toggle('dark', next === 'dark' || next === 'gamification');

    document.querySelectorAll('[data-theme-select]').forEach((el) => {
        const isActive = el.getAttribute('data-theme-select') === next;
        el.setAttribute('aria-pressed', isActive ? 'true' : 'false');
    });

    window.syncChartsTheme();

    if (persistUrl) {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (csrf) {
            fetch(persistUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    Accept: 'application/json',
                },
                body: JSON.stringify({ theme: next }),
            }).catch((err) => console.error('Theme sync error:', err));
        }
    }
};

function initThemeToggle() {
    // 3-way segmented theme buttons
    document.querySelectorAll('[data-theme-select]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const theme = btn.getAttribute('data-theme-select') || 'light';
            const url = btn.dataset.themeUrl || '/theme/toggle';
            window.applyCrmTheme(theme, url);
        });
    });

    // Legacy 2-way toggle button fallback if present on any guest/auxiliary view
    document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const current = getActiveTheme();
            const next = current === 'dark' ? 'light' : 'dark';
            const url = btn.dataset.themeUrl || '/theme/toggle';
            window.applyCrmTheme(next, url);
        });
    });
}

/**
 * Interactive Mission Detail Modal Loader ([data-mission-url])
 */
window.openMissionDetailModal = (url) => {
    const modal = document.getElementById('crm-mission-detail-modal');
    const body = document.getElementById('crm-mission-detail-body');
    if (!modal || !body) return;

    body.innerHTML = `<div class="py-10 text-center text-xs" style="color: var(--text-muted);">Loading mission progress &amp; contributing CRM activity...</div>`;
    window.crmModal.open('crm-mission-detail-modal');

    fetch(url, { headers: { Accept: 'application/json' } })
        .then((res) => res.json())
        .then((data) => {
            if (!data.success || !data.mission) {
                throw new Error('Could not load mission details.');
            }
            const m = data.mission;
            const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            const statusBadge = m.is_completed
                ? `<span class="crm-badge badge-emerald">Completed${m.completed_at ? ' · ' + esc(m.completed_at) : ''}</span>`
                : `<span class="crm-badge badge-blue">In Progress · ${esc(m.remaining)} remaining</span>`;

            const contribHtml = (m.contributing_events && m.contributing_events.length > 0)
                ? m.contributing_events.map((ev) => `
                    <div class="p-2.5 rounded-xl crm-subtle border crm-border flex items-center justify-between gap-2 text-xs">
                        <div class="min-w-0">
                            <div class="font-semibold truncate" style="color: var(--text-primary);">${esc(ev.summary)}</div>
                            <div class="text-[11px]" style="color: var(--text-muted);">${esc(ev.occurred_label || '')}</div>
                        </div>
                        ${ev.points > 0 ? `<span class="crm-badge badge-amber flex-shrink-0">+${Number(ev.points)} pts</span>` : ''}
                    </div>
                `).join('')
                : `<div class="p-4 rounded-xl crm-subtle border crm-border text-center text-xs" style="color: var(--text-muted);">No qualifying CRM activity recorded for this mission window yet.</div>`;

            body.innerHTML = `
                <div class="space-y-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="crm-badge badge-purple">${esc(m.period_label)} Mission</span>
                                ${statusBadge}
                            </div>
                            <h3 class="font-display font-extrabold text-lg mt-2" style="color: var(--text-primary);">${esc(m.title)}</h3>
                            ${m.description ? `<p class="text-xs mt-1" style="color: var(--text-secondary);">${esc(m.description)}</p>` : ''}
                        </div>
                        <div class="text-right flex-shrink-0">
                            <div class="font-display font-extrabold text-2xl text-[#365CF5]">${Number(m.progress_pct)}%</div>
                            <div class="text-[11px]" style="color: var(--text-muted);">${Number(m.current_value)} / ${Number(m.target_value)} ${esc(m.event_unit)}</div>
                        </div>
                    </div>

                    <div class="crm-progress-track !h-2.5">
                        <div class="crm-progress-fill ${m.is_completed ? 'bg-gradient-to-r from-emerald-500 to-teal-400' : 'bg-gradient-to-r from-[#365CF5] to-[#7C5CFC]'}" style="width: ${Number(m.progress_pct)}%;"></div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-xs">
                        <div class="p-2.5 rounded-xl crm-subtle border crm-border">
                            <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Qualifying Activity</span>
                            <strong class="mt-0.5 block">${esc(m.event_label)}</strong>
                        </div>
                        <div class="p-2.5 rounded-xl crm-subtle border crm-border">
                            <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Bonus Award</span>
                            <strong class="mt-0.5 block text-amber-600 dark:text-amber-400">+${Number(m.reward_points)} pts</strong>
                        </div>
                        <div class="p-2.5 rounded-xl crm-subtle border crm-border">
                            <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Badge / Title</span>
                            <strong class="mt-0.5 block">${esc(m.badge_name || m.profile_title || '—')}</strong>
                        </div>
                        <div class="p-2.5 rounded-xl crm-subtle border crm-border">
                            <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Internal Reward</span>
                            <strong class="mt-0.5 block">${esc(m.reward_label || '—')}</strong>
                        </div>
                    </div>

                    <div>
                        <h4 class="font-display font-bold text-xs uppercase tracking-wider mb-2" style="color: var(--text-muted);">Contributing CRM Activity (${m.contributing_events?.length || 0})</h4>
                        <div class="space-y-2 max-h-56 overflow-y-auto">${contribHtml}</div>
                    </div>
                </div>
            `;
            window.refreshIcons();
        })
        .catch(() => {
            body.innerHTML = `<div class="p-4 text-center text-xs text-rose-500">Unable to load mission details right now.</div>`;
        });
};

/**
 * Password Show / Hide Eye Toggle Buttons ([data-password-toggle])
 */
function initPasswordToggles() {
    document.querySelectorAll('[data-password-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-password-toggle');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) return;

            const willShow = input.type === 'password';
            input.type = willShow ? 'text' : 'password';
            btn.setAttribute('aria-pressed', willShow ? 'true' : 'false');
            btn.setAttribute('aria-label', willShow ? 'Hide password' : 'Show password');
            btn.title = willShow ? 'Hide password' : 'Show password';

            const showIcon = btn.querySelector('[data-eye-show]');
            const hideIcon = btn.querySelector('[data-eye-hide]');
            if (showIcon && hideIcon) {
                showIcon.classList.toggle('hidden', willShow);
                hideIcon.classList.toggle('hidden', !willShow);
            }
        });
    });
}

/**
 * Animate Segmented Radial Progress Rings ([data-segmented-ring]) respecting prefers-reduced-motion
 */
function initSegmentedRings() {
    const containers = document.querySelectorAll('[data-segmented-ring]');
    containers.forEach((svg) => {
        const activeTicks = svg.querySelectorAll('[data-seg-active="true"]');
        if (!activeTicks.length) return;
        const activeClass = svg.dataset.segColorClass || 'seg-tick-active';

        if (prefersReducedMotion()) {
            activeTicks.forEach((tick) => {
                tick.classList.remove('seg-tick-inactive');
                tick.classList.add(activeClass);
            });
            return;
        }

        activeTicks.forEach((tick, idx) => {
            setTimeout(() => {
                tick.classList.remove('seg-tick-inactive');
                tick.classList.add(activeClass);
            }, 40 + idx * 18);
        });
    });
}

/**
 * Progressive Mobile List Disclosure ([data-mobile-load-more])
 * Shows initial items (default 4) on mobile/tablet (< 1024px) and opens up to 10 more per click.
 */
function initMobileLoadMore() {
    const containers = document.querySelectorAll('[data-mobile-load-more]');
    if (!containers.length) return;

    containers.forEach((container) => {
        if (container.dataset.loadMoreInit === '1') return;
        container.dataset.loadMoreInit = '1';

        const initialCount = Math.max(1, parseInt(container.dataset.mobileLoadMore || '4', 10) || 4);
        const step = Math.max(1, parseInt(container.dataset.mobileLoadStep || '10', 10) || 10);
        const itemSelector = container.dataset.loadItemSelector || '';

        const getItems = () => {
            if (itemSelector) {
                return Array.from(container.querySelectorAll(itemSelector));
            }
            return Array.from(container.children).filter(
                (el) => !el.hasAttribute('data-load-more-empty') && !el.classList.contains('crm-load-more-wrap')
            );
        };

        const items = getItems();
        if (items.length <= initialCount) return;

        let shown = initialCount;
        const wrap = document.createElement('div');
        wrap.className = 'crm-load-more-wrap lg:hidden';
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'crm-load-more-btn';
        btn.textContent = 'Load More';
        wrap.appendChild(btn);

        if (container.tagName === 'TBODY') {
            const tableWrap = container.closest('.overflow-x-auto') || container.closest('table');
            tableWrap?.insertAdjacentElement('afterend', wrap);
        } else {
            container.insertAdjacentElement('afterend', wrap);
        }

        const apply = () => {
            const isDesktop = window.innerWidth >= 1024;
            items.forEach((el, idx) => {
                if (isDesktop || idx < shown) {
                    if (el.dataset.crmHiddenByLoadMore === '1') {
                        el.style.display = '';
                        delete el.dataset.crmHiddenByLoadMore;
                    }
                } else {
                    el.dataset.crmHiddenByLoadMore = '1';
                    el.style.display = 'none';
                }
            });

            if (isDesktop || shown >= items.length) {
                wrap.style.display = 'none';
            } else {
                wrap.style.display = 'flex';
            }
        };

        btn.addEventListener('click', () => {
            shown = Math.min(items.length, shown + step);
            apply();
        });

        window.addEventListener('resize', apply);
        apply();
    });
}

document.addEventListener('DOMContentLoaded', () => {
    window.refreshIcons();
    initCrmUiControls();
    initSidebarDrawer();
    initMobileLoadMore();
    initThemeToggle();
    initPasswordToggles();
    initCrmNotifications();
    initCountUp();
    initProgressBars();
    initProgressRings();
    initSegmentedRings();
});
