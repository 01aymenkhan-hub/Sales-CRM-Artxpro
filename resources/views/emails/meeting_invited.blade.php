<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Meeting Invitation — SalesCRM ArtxPro</title>
</head>
<body style="margin:0;padding:24px;background:#f4f6fb;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;color:#111827;">
    <table width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;margin:0 auto;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #e5e7eb;">
        <tr>
            <td style="background:#1e3a8a;padding:22px 28px;color:#ffffff;">
                <div style="font-size:12px;letter-spacing:0.08em;text-transform:uppercase;opacity:0.85;">SalesCRM ArtxPro · Day Shift</div>
                <h1 style="margin:6px 0 0;font-size:20px;line-height:1.3;">{{ $meeting->isPhysical() ? 'Physical Meeting' : 'Online Meeting' }} Invitation</h1>
            </td>
        </tr>
        <tr>
            <td style="padding:24px 28px;">
                <p style="margin:0 0 14px;font-size:15px;">Hello <strong>{{ $recipientName }}</strong> ({{ $recipientRole }}),</p>
                <p style="margin:0 0 18px;font-size:14px;color:#374151;line-height:1.6;">
                    You have been invited to an upcoming client meeting. Here are the full client details, schedule, and agenda so you can prepare ahead of time:
                </p>

                <table width="100%" cellpadding="8" cellspacing="0" style="border-collapse:collapse;background:#f9fafb;border:1px solid #e5e7eb;border-radius:10px;font-size:13.5px;margin-bottom:18px;">
                    <tr>
                        <td style="width:36%;color:#6b7280;font-weight:600;border-bottom:1px solid #e5e7eb;">Meeting Title</td>
                        <td style="color:#111827;font-weight:600;border-bottom:1px solid #e5e7eb;">{{ $meeting->title }}</td>
                    </tr>
                    <tr>
                        <td style="color:#6b7280;font-weight:600;border-bottom:1px solid #e5e7eb;">Date &amp; Time (PKT)</td>
                        <td style="color:#111827;border-bottom:1px solid #e5e7eb;">
                            {{ $meeting->getLocalStart('Asia/Karachi')->format('l, M d, Y · g:i A') }} PKT ({{ $meeting->duration_minutes }} min)
                        </td>
                    </tr>
                    <tr>
                        <td style="color:#6b7280;font-weight:600;border-bottom:1px solid #e5e7eb;">Meeting Mode</td>
                        <td style="color:#111827;border-bottom:1px solid #e5e7eb;">{{ $meeting->isPhysical() ? 'Physical / In-Person' : ($meeting->isLegacyZoom() ? 'Online (Zoom — Historical)' : 'Online (Google Meet)') }}</td>
                    </tr>
                    @if($meeting->isPhysical())
                        <tr>
                            <td style="color:#6b7280;font-weight:600;border-bottom:1px solid #e5e7eb;">Location</td>
                            <td style="color:#111827;border-bottom:1px solid #e5e7eb;">
                                {{ $meeting->location_address }}
                                @if($meeting->location_details)
                                    <br><span style="color:#4b5563;">Floor / Dept: {{ $meeting->location_details }}</span>
                                @endif
                            </td>
                        </tr>
                    @endif
                    <tr>
                        <td style="color:#6b7280;font-weight:600;border-bottom:1px solid #e5e7eb;">Client Company</td>
                        <td style="color:#111827;font-weight:600;border-bottom:1px solid #e5e7eb;">{{ $meeting->lead?->business_name ?? 'N/A' }}</td>
                    </tr>
                    <tr>
                        <td style="color:#6b7280;font-weight:600;border-bottom:1px solid #e5e7eb;">Client Contact</td>
                        <td style="color:#111827;border-bottom:1px solid #e5e7eb;">
                            {{ $meeting->lead?->client_name ?? 'N/A' }}
                            @if($meeting->lead?->designation) — {{ $meeting->lead->designation }} @endif
                            @if($meeting->lead?->phone) · {{ $meeting->lead->phone }} @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="color:#6b7280;font-weight:600;border-bottom:1px solid #e5e7eb;">Sales Head &amp; Rep</td>
                        <td style="color:#111827;border-bottom:1px solid #e5e7eb;">
                            Sales Head: <strong>{{ $meeting->salesHead?->name ?? 'Assigned' }}</strong><br>
                            Sales Person: <strong>{{ ($meeting->salesPerson ?? $meeting->closer)?->name ?? 'N/A' }}</strong>
                        </td>
                    </tr>
                    <tr>
                        <td style="color:#6b7280;font-weight:600;">Agenda</td>
                        <td style="color:#111827;line-height:1.5;">{{ $meeting->agenda ?: 'Client discovery & service consultation.' }}</td>
                    </tr>
                </table>

                @if($meeting->isPhysical() && $meeting->effective_maps_url)
                    <p style="margin:0 0 18px;">
                        <a href="{{ $meeting->effective_maps_url }}" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;padding:11px 20px;border-radius:8px;font-weight:600;font-size:14px;">
                            Open Location in Google Maps
                        </a>
                    </p>
                @elseif(!$meeting->isPhysical() && $meeting->effective_join_url)
                    <p style="margin:0 0 10px;">
                        <a href="{{ $meeting->effective_join_url }}" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;padding:11px 20px;border-radius:8px;font-weight:600;font-size:14px;">
                            {{ $meeting->isLegacyZoom() ? 'Join Online Meeting (Zoom)' : 'Join Google Meet' }}
                        </a>
                    </p>
                    <p style="margin:0 0 18px;font-size:12px;color:#4b5563;word-break:break-all;">
                        Direct Link: <a href="{{ $meeting->effective_join_url }}" style="color:#2563eb;">{{ $meeting->effective_join_url }}</a>
                    </p>
                @endif

                <p style="margin:0;font-size:12px;color:#6b7280;">
                    Sent automatically by SalesCRM ArtxPro.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
