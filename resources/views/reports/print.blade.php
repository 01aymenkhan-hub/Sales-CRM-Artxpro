<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>SalesCRM ArtxPro Executive Report ({{ $startDate->format('M d, Y') }} - {{ $endDate->format('M d, Y') }})</title>
    <style>
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; color: #0F172A; margin: 32px; background: #fff; }
        .header { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid #172554; padding-bottom: 14px; margin-bottom: 24px; }
        .title { font-size: 22px; font-weight: 800; color: #172554; margin: 0; }
        .subtitle { font-size: 12px; color: #64748B; margin-top: 4px; }
        .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 24px; }
        .kpi { border: 1px solid #E2E8F0; border-radius: 10px; padding: 14px; background: #F8FAFC; }
        .kpi-label { font-size: 10px; text-transform: uppercase; letter-spacing: 0.06em; color: #64748B; font-weight: 700; }
        .kpi-val { font-size: 22px; font-weight: 800; color: #0F172A; margin-top: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; font-size: 12px; }
        th { background: #172554; color: #fff; text-align: left; padding: 9px 12px; font-size: 11px; text-transform: uppercase; }
        td { border-bottom: 1px solid #E2E8F0; padding: 9px 12px; }
        .print-btn { padding: 8px 16px; background: #365CF5; color: #fff; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; }
        @media print { .no-print { display: none; } body { margin: 12px; } }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <h1 class="title">SalesCRM ArtxPro — Executive Performance Report</h1>
            <div class="subtitle">Period: {{ $startDate->format('M d, Y') }} to {{ $endDate->format('M d, Y') }} · Generated {{ now('Asia/Karachi')->format('M d, Y g:i A') }} PKT</div>
        </div>
        <button class="print-btn no-print" onclick="window.print()">Print / Save as PDF</button>
    </div>

    <div class="grid">
        <div class="kpi"><div class="kpi-label">Total Leads</div><div class="kpi-val">{{ number_format($totalLeads) }}</div></div>
        <div class="kpi"><div class="kpi-label">Meetings</div><div class="kpi-val">{{ number_format($totalMeetings) }}</div></div>
        <div class="kpi"><div class="kpi-label">Deals Won</div><div class="kpi-val">{{ number_format($approvedDeals) }}</div></div>
        <div class="kpi">
            <div class="kpi-label">Won Revenue ({{ $currency }})</div>
            <div class="kpi-val">{{ $currency }} {{ number_format($approvedRevenue, 0) }}</div>
            <div style="font-size:11px;color:#64748B;margin-top:4px;">New: {{ number_format($newClientRevenue, 0) }} · Existing: {{ number_format($existingClientRevenue, 0) }}</div>
        </div>
    </div>

    <h2 style="font-size: 15px; color: #172554; margin-bottom: 8px;">Verified Team Performance Standings</h2>
    <table>
        <thead>
            <tr>
                <th>Rank</th>
                <th>Team Member</th>
                <th>Role</th>
                <th>Primary Verified Metric</th>
                <th>Target Completion</th>
                <th>Performance Score</th>
            </tr>
        </thead>
        <tbody>
            @forelse($overallBoard as $row)
                <tr>
                    <td><strong>#{{ $row['rank'] }}</strong></td>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['role'] }}</td>
                    <td>{{ $row['primary_metric_label'] }}: {{ $row['primary_metric_value'] }} ({{ $row['secondary_metric_value'] }})</td>
                    <td>{{ $row['target_completion_pct'] }}%</td>
                    <td><strong>{{ $row['performance_score'] }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align: center; color: #64748B;">No active sales personnel records in this period.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
