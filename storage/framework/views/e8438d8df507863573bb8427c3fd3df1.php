<?php $__env->startSection('title', 'Book Meeting (Online / Physical)'); ?>
<?php $__env->startSection('header_title', 'Book Online or Physical Meeting'); ?>
<?php $__env->startSection('header_subtitle', 'Sales Head is mandatory on every meeting · Invite developers/marketing via email · Auto-sends client confirmation'); ?>

<?php $__env->startSection('content'); ?>
<div class="max-w-4xl mx-auto">
    <div class="crm-card p-6">
        <form method="POST" action="<?php echo e(route('meetings.store')); ?>" id="book-meeting-form" class="space-y-6">
            <?php echo csrf_field(); ?>

            <!-- Meeting Mode Toggle: Online vs Physical -->
            <div>
                <label class="crm-label">Meeting Mode <span class="text-rose-500">*</span></label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="p-4 rounded-2xl border-2 cursor-pointer transition-all flex items-start gap-3" id="mode-card-online">
                        <input type="radio" name="meeting_mode" value="online" <?php echo e(old('meeting_mode', 'online') === 'online' ? 'checked' : ''); ?> onchange="toggleMeetingMode()" class="mt-1 text-[#365CF5]">
                        <div>
                            <div class="font-display font-bold text-sm flex items-center gap-1.5" style="color: var(--text-primary);">
                                <i data-lucide="video" class="w-4 h-4 text-[#365CF5]"></i> Online Meeting (Zoom)
                            </div>
                            <p class="text-xs mt-0.5" style="color: var(--text-muted);">Auto-creates Zoom link &amp; syncs to Google Calendar + sends email invites.</p>
                        </div>
                    </label>
                    <label class="p-4 rounded-2xl border-2 cursor-pointer transition-all flex items-start gap-3" id="mode-card-physical">
                        <input type="radio" name="meeting_mode" value="physical" <?php echo e(old('meeting_mode') === 'physical' ? 'checked' : ''); ?> onchange="toggleMeetingMode()" class="mt-1 text-amber-500">
                        <div>
                            <div class="font-display font-bold text-sm flex items-center gap-1.5" style="color: var(--text-primary);">
                                <i data-lucide="map-pin" class="w-4 h-4 text-amber-500"></i> Physical Meeting (In-Person)
                            </div>
                            <p class="text-xs mt-0.5" style="color: var(--text-muted);">Google Maps location + directions link + optional Floor / Department details.</p>
                        </div>
                    </label>
                </div>
            </div>

            <!-- Lead & Title -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="crm-label">Select Lead / Client <span class="text-rose-500">*</span></label>
                    <select name="lead_id" required class="crm-select">
                        <option value="">-- Choose Lead --</option>
                        <?php $__currentLoopData = $leads; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $l): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($l->id); ?>" <?php echo e((int) old('lead_id', $lead?->id) === (int) $l->id ? 'selected' : ''); ?>>
                                <?php echo e($l->business_name); ?> — <?php echo e($l->client_name); ?> (<?php echo e($l->phone); ?>)
                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label class="crm-label">Meeting Title (Optional)</label>
                    <input type="text" name="title" value="<?php echo e(old('title')); ?>" placeholder="e.g. Website & SEO Discovery Meeting" class="crm-input">
                </div>
            </div>

            <!-- Physical Meeting Location Section (Google Maps Places Autocomplete + Floor/Department) -->
            <div id="physical-location-section" class="hidden p-4 rounded-2xl border border-amber-300 dark:border-amber-700/60 bg-amber-50/50 dark:bg-amber-950/20 space-y-3.5">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="font-display font-bold text-sm flex items-center gap-1.5 text-amber-800 dark:text-amber-200">
                        <i data-lucide="map-pinned" class="w-4 h-4"></i> Physical Meeting Location (Google Maps)
                    </h3>
                    <span class="text-[11px] font-semibold" style="color: var(--text-muted);">
                        <?php echo e($googleMapsApiKey ? 'Places Autocomplete Active' : 'Smart Google Maps Link Auto-Generated'); ?>

                    </span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                    <div class="md:col-span-2">
                        <label class="crm-label">Meeting Location / Office Address <span class="text-rose-500">*</span></label>
                        <input type="text" name="location_address" id="location_address" value="<?php echo e(old('location_address')); ?>"
                               placeholder="Search office, plaza, or street address (e.g. Shahrah-e-Faisal, Karachi)"
                               class="crm-input" oninput="updateFallbackMapsPreview()">
                        <input type="hidden" name="location_place_id" id="location_place_id" value="<?php echo e(old('location_place_id')); ?>">
                        <input type="hidden" name="location_lat" id="location_lat" value="<?php echo e(old('location_lat')); ?>">
                        <input type="hidden" name="location_lng" id="location_lng" value="<?php echo e(old('location_lng')); ?>">
                    </div>

                    <div>
                        <label class="crm-label">Floor / Office / Department (Optional)</label>
                        <input type="text" name="location_details" value="<?php echo e(old('location_details')); ?>"
                               placeholder="e.g. 4th Floor, Suite 402, Marketing Dept" class="crm-input">
                    </div>

                    <div>
                        <label class="crm-label">Google Maps Link (Auto-Generated / Custom)</label>
                        <input type="url" name="location_maps_url" id="location_maps_url" value="<?php echo e(old('location_maps_url')); ?>"
                               placeholder="https://www.google.com/maps/search/?api=1&query=..." class="crm-input">
                    </div>
                </div>
            </div>

            <!-- Date, Time, Duration, Timezone -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                    <label class="crm-label">Meeting Date <span class="text-rose-500">*</span></label>
                    <input type="date" name="meeting_date" id="meeting_date" value="<?php echo e(old('meeting_date', now('Asia/Karachi')->addDay()->format('Y-m-d'))); ?>" required class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Start Time <span class="text-rose-500">*</span></label>
                    <input type="time" name="meeting_time" id="meeting_time" value="<?php echo e(old('meeting_time', '11:00')); ?>" required class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Duration</label>
                    <select name="duration_minutes" id="duration_minutes" class="crm-select">
                        <?php $__currentLoopData = [30, 45, 60, 90, 120]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $mins): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($mins); ?>" <?php echo e((int) old('duration_minutes', $defaultDuration) === $mins ? 'selected' : ''); ?>><?php echo e($mins); ?> Minutes</option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label class="crm-label">Timezone <span class="text-rose-500">*</span></label>
                    <select name="client_timezone" id="client_timezone" required class="crm-select">
                        <option value="Asia/Karachi" <?php echo e(old('client_timezone', 'Asia/Karachi') === 'Asia/Karachi' ? 'selected' : ''); ?>>Asia/Karachi (PKT)</option>
                        <?php $__currentLoopData = $timezones; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tz): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <?php if($tz !== 'Asia/Karachi'): ?>
                                <option value="<?php echo e($tz); ?>" <?php echo e(old('client_timezone') === $tz ? 'selected' : ''); ?>><?php echo e($tz); ?></option>
                            <?php endif; ?>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
            </div>

            <!-- Participants: Mandatory Sales Head + Sales Person + Live Availability Checker -->
            <div class="p-4 rounded-2xl border crm-border bg-slate-50/70 dark:bg-slate-900/40 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Required Participants</h3>
                        <p class="text-xs" style="color: var(--text-muted);">Sales Head is mandatory on every Online &amp; Physical meeting. Double-booking is blocked for both.</p>
                    </div>
                    <button type="button" onclick="checkSlotAvailability()" class="btn-secondary text-xs py-1.5 px-3 cursor-pointer">
                        <i data-lucide="clock-check" class="w-3.5 h-3.5 text-[#365CF5]"></i> Verify Availability
                    </button>
                </div>

                <div id="availability-feedback" class="hidden p-3 rounded-xl text-xs font-semibold"></div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="crm-label">Sales Head (Mandatory) <span class="text-rose-500">*</span></label>
                        <select name="sales_head_id" id="sales_head_id" required class="crm-select">
                            <?php $__currentLoopData = $salesHeads; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $head): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($head->id); ?>" <?php echo e((int) old('sales_head_id') === (int) $head->id ? 'selected' : ''); ?>>
                                    <?php echo e($head->name); ?> (Sales Head)
                                </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <div>
                        <label class="crm-label">Sales Person</label>
                        <select name="sales_person_id" id="sales_person_id" class="crm-select">
                            <?php if(auth()->user()->isSalesPerson()): ?>
                                <option value="<?php echo e(auth()->id()); ?>" selected><?php echo e(auth()->user()->name); ?> (You)</option>
                            <?php else: ?>
                                <option value="">Sales Head Only / Lead Owner</option>
                            <?php endif; ?>
                            <?php $__currentLoopData = $salesPersons; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <?php if(!auth()->user()->isSalesPerson() || (int) $sp->id !== (int) auth()->id()): ?>
                                    <option value="<?php echo e($sp->id); ?>" <?php echo e((int) old('sales_person_id', $lead?->assigned_sales_person_id) === (int) $sp->id ? 'selected' : ''); ?>>
                                        <?php echo e($sp->name); ?>

                                    </option>
                                <?php endif; ?>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Dynamic External Invitees (+ Invite Member: Developer, Marketing, etc.) -->
            <div class="p-4 rounded-2xl border crm-border space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Invite Other Members (Developer, Marketing, Designer, etc.)</h3>
                        <p class="text-xs" style="color: var(--text-muted);">Each invited member receives an email with meeting link/map, client details, and agenda.</p>
                    </div>
                    <button type="button" onclick="addInviteeRow()" class="btn-secondary text-xs py-1.5 px-3 cursor-pointer">
                        <i data-lucide="user-plus" class="w-3.5 h-3.5"></i> + Invite Member
                    </button>
                </div>

                <div id="invitees-container" class="space-y-2">
                    <div class="invitee-row grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                        <input type="email" name="invitees[0][email]" placeholder="member@artxpro.com" class="crm-input text-xs sm:col-span-5">
                        <input type="text" name="invitees[0][name]" placeholder="Name (Optional)" class="crm-input text-xs sm:col-span-3">
                        <input type="text" name="invitees[0][role_label]" placeholder="Role (Developer / Marketing)" class="crm-input text-xs sm:col-span-3">
                        <button type="button" onclick="this.closest('.invitee-row').remove()" class="p-2 rounded-lg text-rose-500 hover:bg-rose-500/10 sm:col-span-1 cursor-pointer">✕</button>
                    </div>
                </div>
            </div>

            <!-- Mandatory Agenda & Notes -->
            <div class="space-y-4">
                <div>
                    <label class="crm-label">Meeting Agenda <span class="text-rose-500">*</span></label>
                    <textarea name="agenda" rows="3" required placeholder="Outline key points to discuss (shared in invitation emails to team & client)..." class="crm-input"><?php echo e(old('agenda')); ?></textarea>
                </div>
                <div>
                    <label class="crm-label">Internal Preparation Notes (Optional)</label>
                    <textarea name="notes" rows="2" placeholder="Budget expectations, competitor references, or internal notes..." class="crm-input"><?php echo e(old('notes')); ?></textarea>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-4 border-t crm-border">
                <a href="<?php echo e(route('meetings.index')); ?>" class="btn-secondary text-xs py-2.5 px-4">Cancel</a>
                <button type="submit" class="btn-primary text-xs py-2.5 px-6 cursor-pointer">
                    <i data-lucide="calendar-check" class="w-4 h-4"></i> Confirm Meeting &amp; Send Email Invites
                </button>
            </div>
        </form>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
<script>
let inviteeIdx = 1;
function addInviteeRow() {
    const wrap = document.getElementById('invitees-container');
    const div = document.createElement('div');
    div.className = 'invitee-row grid grid-cols-1 sm:grid-cols-12 gap-2 items-center';
    div.innerHTML = `
        <input type="email" name="invitees[${inviteeIdx}][email]" placeholder="member@artxpro.com" class="crm-input text-xs sm:col-span-5">
        <input type="text" name="invitees[${inviteeIdx}][name]" placeholder="Name (Optional)" class="crm-input text-xs sm:col-span-3">
        <input type="text" name="invitees[${inviteeIdx}][role_label]" placeholder="Role (Developer / Marketing)" class="crm-input text-xs sm:col-span-3">
        <button type="button" onclick="this.closest('.invitee-row').remove()" class="p-2 rounded-lg text-rose-500 hover:bg-rose-500/10 sm:col-span-1 cursor-pointer">✕</button>
    `;
    wrap.appendChild(div);
    inviteeIdx++;
}

function toggleMeetingMode() {
    const mode = document.querySelector('input[name="meeting_mode"]:checked')?.value || 'online';
    const isPhysical = mode === 'physical';
    document.getElementById('physical-location-section').classList.toggle('hidden', !isPhysical);
    document.getElementById('location_address').required = isPhysical;

    document.getElementById('mode-card-online').classList.toggle('border-[#365CF5]', !isPhysical);
    document.getElementById('mode-card-online').classList.toggle('crm-border', isPhysical);
    document.getElementById('mode-card-physical').classList.toggle('border-amber-500', isPhysical);
    document.getElementById('mode-card-physical').classList.toggle('crm-border', !isPhysical);
}

function updateFallbackMapsPreview() {
    const addr = document.getElementById('location_address').value.trim();
    const urlField = document.getElementById('location_maps_url');
    if (addr && !document.getElementById('location_place_id').value) {
        urlField.value = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(addr);
    }
}

async function checkSlotAvailability() {
    const fb = document.getElementById('availability-feedback');
    fb.classList.remove('hidden', 'bg-emerald-500/15', 'text-emerald-700', 'bg-rose-500/15', 'text-rose-700');
    fb.textContent = 'Checking Sales Head & Sales Person schedules...';

    try {
        const res = await fetch(<?php echo json_encode(route('meetings.check_availability'), 15, 512) ?>, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json',
            },
            body: JSON.stringify({
                meeting_date: document.getElementById('meeting_date').value,
                meeting_time: document.getElementById('meeting_time').value,
                duration_minutes: document.getElementById('duration_minutes').value,
                client_timezone: document.getElementById('client_timezone').value,
                sales_head_id: document.getElementById('sales_head_id').value,
                sales_person_id: document.getElementById('sales_person_id').value || null,
            }),
        });
        const data = await res.json();
        if (!data.success) {
            fb.classList.add('bg-rose-500/15', 'text-rose-700');
            fb.textContent = data.message || 'Slot unavailable.';
            return;
        }
        if (data.sales_head_available) {
            fb.classList.add('bg-emerald-500/15', 'text-emerald-700');
            fb.textContent = `✓ Sales Head (${data.sales_head?.name}) is AVAILABLE for ${data.viewer_slot_label}.`;
        } else {
            fb.classList.add('bg-rose-500/15', 'text-rose-700');
            fb.textContent = `✕ Sales Head (${data.sales_head?.name}) conflict: ${data.sales_head?.reason}. Please pick another time.`;
        }
    } catch (err) {
        fb.classList.add('bg-rose-500/15', 'text-rose-700');
        fb.textContent = 'Error checking availability.';
    }
}

document.addEventListener('DOMContentLoaded', () => {
    toggleMeetingMode();
});

window.initPhysicalPlacesAutocomplete = function() {
    const input = document.getElementById('location_address');
    if (!input || !window.google?.maps?.places) return;
    const ac = new google.maps.places.Autocomplete(input, { fields: ['place_id', 'formatted_address', 'geometry', 'url', 'name'] });
    ac.addListener('place_changed', () => {
        const place = ac.getPlace();
        document.getElementById('location_place_id').value = place.place_id || '';
        if (place.formatted_address) input.value = place.formatted_address;
        if (place.geometry?.location) {
            document.getElementById('location_lat').value = place.geometry.location.lat();
            document.getElementById('location_lng').value = place.geometry.location.lng();
        }
        document.getElementById('location_maps_url').value = place.url || ('https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(input.value));
    });
};
</script>
<?php if($googleMapsApiKey): ?>
    <script src="https://maps.googleapis.com/maps/api/js?key=<?php echo e(urlencode($googleMapsApiKey)); ?>&libraries=places&callback=initPhysicalPlacesAutocomplete" async defer></script>
<?php endif; ?>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/meetings/create.blade.php ENDPATH**/ ?>