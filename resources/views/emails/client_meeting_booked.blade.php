<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Meeting Confirmed — ArtxPro</title>
</head>
<body style="margin:0;padding:24px;background:#f4f6fb;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;color:#111827;">
    <table width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;margin:0 auto;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #e5e7eb;">
        <tr>
            <td style="background:#0f766e;padding:22px 28px;color:#ffffff;">
                <div style="font-size:12px;letter-spacing:0.08em;text-transform:uppercase;opacity:0.85;">ArtxPro</div>
                <h1 style="margin:6px 0 0;font-size:20px;line-height:1.3;">Your Meeting is Confirmed!</h1>
            </td>
        </tr>
        <tr>
            <td style="padding:24px 28px;">
                <p style="margin:0 0 14px;font-size:15px;">Dear <strong>{{ $meeting->lead?->client_name ?: $meeting->lead?->business_name }}</strong>,</p>
                <p style="margin:0 0 18px;font-size:14px;color:#374151;line-height:1.6;">
                    Thank you for scheduling time with our team at <strong>ArtxPro</strong>. Your meeting has been booked and confirmed. Here are your details:
                </p>

                <table width="100%" cellpadding="8" cellspacing="0" style="border-collapse:collapse;background:#f9fafb;border:1px solid #e5e7eb;border-radius:10px;font-size:13.5px;margin-bottom:18px;">
                    <tr>
                        <td style="width:35%;color:#6b7280;font-weight:600;border-bottom:1px solid #e5e7eb;">Topic</td>
                        <td style="color:#111827;font-weight:600;border-bottom:1px solid #e5e7eb;">{{ $meeting->title }}</td>
                    </tr>
                    <tr>
                        <td style="color:#6b7280;font-weight:600;border-bottom:1px solid #e5e7eb;">Date &amp; Time</td>
                        <td style="color:#111827;border-bottom:1px solid #e5e7eb;">
                            {{ $meeting->getLocalStart($meeting->client_timezone ?: 'Asia/Karachi')->format('l, M d, Y · g:i A T') }} ({{ $meeting->duration_minutes }} min)
                        </td>
                    </tr>
                    <tr>
                        <td style="color:#6b7280;font-weight:600;border-bottom:1px solid #e5e7eb;">Format</td>
                        <td style="color:#111827;border-bottom:1px solid #e5e7eb;">{{ $meeting->isPhysical() ? 'In-Person Meeting' : ($meeting->isLegacyZoom() ? 'Online Video Consultation (Zoom)' : 'Online Video Consultation (Google Meet)') }}</td>
                    </tr>
                    @if($meeting->isPhysical())
                        <tr>
                            <td style="color:#6b7280;font-weight:600;border-bottom:1px solid #e5e7eb;">Location</td>
                            <td style="color:#111827;border-bottom:1px solid #e5e7eb;">
                                {{ $meeting->location_address }}
                                @if($meeting->location_details)
                                    <br><span style="color:#4b5563;">{{ $meeting->location_details }}</span>
                                @endif
                            </td>
                        </tr>
                    @endif
                    <tr>
                        <td style="color:#6b7280;font-weight:600;">Agenda</td>
                        <td style="color:#111827;line-height:1.5;">{{ $meeting->agenda ?: 'Discussion of your project requirements and tailored solutions.' }}</td>
                    </tr>
                </table>

                @if($meeting->isPhysical() && $meeting->effective_maps_url)
                    <p style="margin:0 0 18px;">
                        <a href="{{ $meeting->effective_maps_url }}" style="display:inline-block;background:#0f766e;color:#ffffff;text-decoration:none;padding:11px 20px;border-radius:8px;font-weight:600;font-size:14px;">
                            View Directions on Google Maps
                        </a>
                    </p>
                @elseif(!$meeting->isPhysical() && $meeting->effective_join_url)
                    <p style="margin:0 0 10px;">
                        <a href="{{ $meeting->effective_join_url }}" style="display:inline-block;background:#0f766e;color:#ffffff;text-decoration:none;padding:11px 20px;border-radius:8px;font-weight:600;font-size:14px;">
                            {{ $meeting->isLegacyZoom() ? 'Join Zoom Meeting' : 'Join Google Meet' }}
                        </a>
                    </p>
                    <p style="margin:0 0 18px;font-size:12px;color:#4b5563;word-break:break-all;">
                        Direct Link: <a href="{{ $meeting->effective_join_url }}" style="color:#0f766e;">{{ $meeting->effective_join_url }}</a>
                    </p>
                @endif

                <p style="margin:0;font-size:13px;color:#4b5563;">
                    Point of contact: <strong>{{ ($meeting->salesPerson ?? $meeting->closer)?->name ?? $meeting->salesHead?->name ?? 'ArtxPro Sales Team' }}</strong>
                    @if(($meeting->salesPerson ?? $meeting->closer)?->phone)
                        · {{ ($meeting->salesPerson ?? $meeting->closer)->phone }}
                    @endif
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
