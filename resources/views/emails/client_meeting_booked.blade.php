<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meeting Confirmed — SalesCRM ArtxPro</title>
</head>
<body style="margin:0;padding:24px 12px;background:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">
    @php
        $tz = $meeting->client_timezone ?: 'Asia/Karachi';
        $startLocal = $meeting->getLocalStart($tz)->format('l, M d, Y · g:i A');
        $endLocal = $meeting->getLocalEnd($tz)->format('g:i A T');
        $formatLabel = $meeting->isPhysical() ? 'In-Person Meeting' : ($meeting->isLegacyZoom() ? 'Online Video Call (Zoom)' : 'Online Video Call (Google Meet)');
        $contactRep = $meeting->salesPerson ?? $meeting->closer ?? $meeting->salesHead;
    @endphp
    <table width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e2e8f0;box-shadow:0 4px 18px rgba(15,23,42,0.05);">
        <tr>
            <td style="background:#0f766e;padding:24px 28px;color:#ffffff;">
                <div style="font-size:11px;font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:#99f6e4;">SalesCRM ArtxPro</div>
                <h1 style="margin:6px 0 0;font-size:20px;font-weight:700;line-height:1.3;color:#ffffff;">Your Meeting is Confirmed</h1>
                <div style="margin-top:6px;font-size:13px;color:#ccfbf1;">{{ $startLocal }} – {{ $endLocal }} ({{ $meeting->duration_minutes }} min)</div>
            </td>
        </tr>

        <tr>
            <td style="padding:26px 28px;">
                <p style="margin:0 0 14px;font-size:14.5px;color:#0f172a;">Dear <strong>{{ $meeting->lead?->client_name ?: $meeting->lead?->business_name }}</strong>,</p>
                <p style="margin:0 0 18px;font-size:14px;color:#334155;line-height:1.6;">
                    Thank you for scheduling with <strong>ArtxPro</strong>. Your meeting details are summarized below:
                </p>

                <table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;margin-bottom:18px;">
                    <tr>
                        <td style="padding:11px 16px;width:32%;font-size:12px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.04em;border-bottom:1px solid #e2e8f0;">Topic</td>
                        <td style="padding:11px 16px;font-size:13.5px;font-weight:600;color:#0f172a;border-bottom:1px solid #e2e8f0;">{{ $meeting->title }}</td>
                    </tr>
                    <tr>
                        <td style="padding:11px 16px;font-size:12px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.04em;border-bottom:1px solid #e2e8f0;">Format</td>
                        <td style="padding:11px 16px;font-size:13.5px;color:#0f172a;border-bottom:1px solid #e2e8f0;">{{ $formatLabel }}</td>
                    </tr>
                    <tr>
                        <td style="padding:11px 16px;font-size:12px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.04em;border-bottom:1px solid #e2e8f0;vertical-align:top;">ArtxPro Team</td>
                        <td style="padding:11px 16px;font-size:13px;color:#0f172a;line-height:1.65;border-bottom:1px solid #e2e8f0;">
                            @if($meeting->salesHead)
                                <div><strong>{{ $meeting->salesHead->clean_name }}</strong> — <span style="color:#475569;">Sales Head</span></div>
                            @endif
                            @php $sp = $meeting->salesPerson ?? $meeting->closer; @endphp
                            @if($sp && (!$meeting->salesHead || $sp->id !== $meeting->salesHead->id))
                                <div><strong>{{ $sp->clean_name }}</strong> — <span style="color:#475569;">Sales Person</span></div>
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
                            <td style="padding:11px 16px;font-size:13.5px;color:#0f172a;">{{ $tz }}</td>
                        </tr>
                    @endif
                </table>

                <div style="background:#f8fafc;border-left:4px solid #0f766e;border-radius:8px;padding:12px 16px;margin-bottom:20px;">
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;margin-bottom:4px;">Agenda</div>
                    <div style="font-size:13.5px;color:#1e293b;line-height:1.55;white-space:pre-line;">{{ $meeting->agenda ?: 'Discussion of your project requirements and tailored solutions.' }}</div>
                </div>

                @if($meeting->isPhysical() && $meeting->effective_maps_url)
                    <p style="margin:0 0 18px;">
                        <a href="{{ $meeting->effective_maps_url }}" style="display:inline-block;background:#0f766e;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:10px;font-weight:600;font-size:14px;">
                            View Directions on Google Maps
                        </a>
                    </p>
                @elseif(!$meeting->isPhysical() && $meeting->effective_join_url)
                    <p style="margin:0 0 8px;">
                        <a href="{{ $meeting->effective_join_url }}" style="display:inline-block;background:#0f766e;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:10px;font-weight:600;font-size:14px;">
                            {{ $meeting->isLegacyZoom() ? 'Join Zoom Meeting' : 'Join Google Meet' }}
                        </a>
                    </p>
                    <p style="margin:0 0 18px;font-size:12px;color:#64748b;word-break:break-all;">
                        Direct Link: <a href="{{ $meeting->effective_join_url }}" style="color:#0f766e;">{{ $meeting->effective_join_url }}</a>
                    </p>
                @endif

                <div style="padding-top:16px;border-top:1px solid #e2e8f0;font-size:13px;color:#475569;">
                    Point of contact: <strong>{{ $contactRep?->name ?? 'ArtxPro Sales Team' }}</strong>@if($contactRep?->phone) · {{ $contactRep->phone }}@endif
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
