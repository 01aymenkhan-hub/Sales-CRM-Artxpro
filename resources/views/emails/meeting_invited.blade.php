<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meeting Invitation — SalesCRM ArtxPro</title>
</head>
<body style="margin:0;padding:24px 12px;background:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">
    @php
        $company = $meeting->lead?->business_name ?? 'Client';
        $cleanTitle = trim((string) $meeting->title);
        $headline = ($cleanTitle !== '' && stripos($cleanTitle, $company) === false) ? "{$cleanTitle} — {$company}" : ($cleanTitle ?: $company);
        $startPkt = $meeting->getLocalStart('Asia/Karachi')->format('l, M d, Y · g:i A');
        $endPkt = $meeting->getLocalEnd('Asia/Karachi')->format('g:i A');
        $formatLabel = $meeting->isPhysical() ? 'Physical Meeting' : ($meeting->isLegacyZoom() ? 'Online (Zoom)' : 'Online (Google Meet)');
    @endphp
    <table width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e2e8f0;box-shadow:0 4px 18px rgba(15,23,42,0.05);">
        <tr>
            <td style="background:#0f172a;padding:24px 28px;color:#ffffff;">
                <div style="font-size:11px;font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:#93c5fd;">SalesCRM ArtxPro</div>
                <h1 style="margin:6px 0 0;font-size:20px;font-weight:700;line-height:1.3;color:#ffffff;">{{ $headline }}</h1>
                <div style="margin-top:6px;font-size:13px;color:#cbd5e1;">{{ $startPkt }} – {{ $endPkt }} PKT ({{ $meeting->duration_minutes }} min)</div>
            </td>
        </tr>

        <tr>
            <td style="padding:26px 28px;">
                <p style="margin:0 0 16px;font-size:14px;color:#334155;line-height:1.6;">
                    Hello <strong>{{ $recipientName }}</strong>, you have been invited to an upcoming client meeting as <strong>{{ $recipientRole }}</strong>.
                </p>

                <table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;margin-bottom:18px;">
                    <tr>
                        <td style="padding:11px 16px;width:32%;font-size:12px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.04em;border-bottom:1px solid #e2e8f0;">Format</td>
                        <td style="padding:11px 16px;font-size:13.5px;font-weight:600;color:#0f172a;border-bottom:1px solid #e2e8f0;">{{ $formatLabel }}</td>
                    </tr>
                    <tr>
                        <td style="padding:11px 16px;font-size:12px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.04em;border-bottom:1px solid #e2e8f0;">Client</td>
                        <td style="padding:11px 16px;font-size:13.5px;color:#0f172a;border-bottom:1px solid #e2e8f0;">
                            <strong>{{ $company }}</strong>
                            @if($meeting->lead?->client_name)
                                <br><span style="color:#475569;">{{ $meeting->lead->client_name }}@if($meeting->lead?->designation) · {{ $meeting->lead->designation }}@endif @if($meeting->lead?->phone) · {{ $meeting->lead->phone }}@endif</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:11px 16px;font-size:12px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.04em;border-bottom:1px solid #e2e8f0;vertical-align:top;">Guests</td>
                        <td style="padding:11px 16px;font-size:13px;color:#0f172a;line-height:1.65;border-bottom:1px solid #e2e8f0;">
                            @if($meeting->salesHead)
                                <div><strong>{{ $meeting->salesHead->clean_name }}</strong> — <span style="color:#475569;">Sales Head</span>@if($meeting->salesHead->email) <span style="color:#64748b;">({{ $meeting->salesHead->email }})</span>@endif</div>
                            @endif
                            @php $sp = $meeting->salesPerson ?? $meeting->closer; @endphp
                            @if($sp && (!$meeting->salesHead || $sp->id !== $meeting->salesHead->id))
                                <div><strong>{{ $sp->clean_name }}</strong> — <span style="color:#475569;">Sales Person</span>@if($sp->email) <span style="color:#64748b;">({{ $sp->email }})</span>@endif</div>
                            @endif
                            @foreach($meeting->invitees as $inv)
                                <div>
                                    @if($inv->name)
                                        <strong>{{ $inv->name }}</strong> <span style="color:#64748b;">({{ $inv->email }})</span>
                                    @else
                                        <strong>{{ $inv->email }}</strong>
                                    @endif
                                    — <span style="color:#475569;">{{ $inv->role_label ?: 'Team Member' }}</span>
                                </div>
                            @endforeach
                        </td>
                    </tr>
                    @if($meeting->isPhysical())
                        <tr>
                            <td style="padding:11px 16px;font-size:12px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.04em;">Location</td>
                            <td style="padding:11px 16px;font-size:13.5px;color:#0f172a;">
                                {{ $meeting->location_address }}
                                @if($meeting->location_details)
                                    <br><span style="color:#475569;">{{ $meeting->location_details }}</span>
                                @endif
                            </td>
                        </tr>
                    @else
                        <tr>
                            <td style="padding:11px 16px;font-size:12px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.04em;">Timezone</td>
                            <td style="padding:11px 16px;font-size:13.5px;color:#0f172a;">{{ $meeting->client_timezone ?: 'Asia/Karachi' }}</td>
                        </tr>
                    @endif
                </table>

                <div style="background:#f8fafc;border-left:4px solid #365cf5;border-radius:8px;padding:12px 16px;margin-bottom:20px;">
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;margin-bottom:4px;">Agenda</div>
                    <div style="font-size:13.5px;color:#1e293b;line-height:1.55;white-space:pre-line;">{{ $meeting->agenda ?: 'Client discovery & consultation.' }}</div>
                </div>

                @if($meeting->isPhysical() && $meeting->effective_maps_url)
                    <p style="margin:0 0 18px;">
                        <a href="{{ $meeting->effective_maps_url }}" style="display:inline-block;background:#365cf5;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:10px;font-weight:600;font-size:14px;">
                            Open Location in Google Maps
                        </a>
                    </p>
                @elseif(!$meeting->isPhysical() && $meeting->effective_join_url)
                    <p style="margin:0 0 8px;">
                        <a href="{{ $meeting->effective_join_url }}" style="display:inline-block;background:#365cf5;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:10px;font-weight:600;font-size:14px;">
                            {{ $meeting->isLegacyZoom() ? 'Join Zoom Meeting' : 'Join Google Meet' }}
                        </a>
                    </p>
                    <p style="margin:0 0 18px;font-size:12px;color:#64748b;word-break:break-all;">
                        Meeting Link: <a href="{{ $meeting->effective_join_url }}" style="color:#365cf5;">{{ $meeting->effective_join_url }}</a>
                    </p>
                @endif

                <div style="padding-top:16px;border-top:1px solid #e2e8f0;font-size:12px;color:#94a3b8;">
                    SalesCRM ArtxPro · Automated Meeting Notification
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
