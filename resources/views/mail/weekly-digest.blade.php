@php($n = fn ($v, $u = '') => \App\Services\Reports\WeeklyDigestService::number($v, $u))
<!doctype html>
<html lang="id">
<body style="margin:0;padding:24px;background:#f5f2ee;font-family:Arial,Helvetica,sans-serif;color:#222">
<table role="presentation" width="100%" style="max-width:620px;margin:0 auto;background:#fff;border-radius:12px;padding:24px">
<tr><td>
  <p style="margin:0;color:#c2620a;font-size:11px;letter-spacing:1px;font-weight:bold">LAPORAN MINGGUAN</p>
  <h1 style="margin:6px 0 16px;font-size:20px">{{ $workspaceName }}</h1>
  @foreach ($sections as $s)
    <h2 style="font-size:16px;margin:20px 0 4px">{{ '@'.$s['username'] }}</h2>
    <p style="margin:0 0 10px;color:#777;font-size:12px">{{ $s['period']['since'] }} – {{ $s['period']['until'] }} · dibanding 7 hari sebelumnya</p>
    <table role="presentation" width="100%" style="border-collapse:collapse;font-size:13px">
      @foreach ($s['kpis'] as $kpi)
        <tr>
          <td style="padding:6px 0;border-bottom:1px solid #eee">{{ $kpi['label'] }}</td>
          <td style="padding:6px 0;border-bottom:1px solid #eee;text-align:right;font-weight:bold">{{ $n($kpi['value'], $kpi['unit'] ?? '') }}</td>
          <td style="padding:6px 0 6px 10px;border-bottom:1px solid #eee;text-align:right;color:{{ ($kpi['change_pct'] ?? 0) >= 0 ? '#1d8a4e' : '#c0392b' }}">
            {{ $kpi['change_pct'] === null ? '—' : (($kpi['change_pct'] >= 0 ? '+' : '').$kpi['change_pct'].'%') }}
          </td>
        </tr>
      @endforeach
    </table>
    @if ($s['inbox']['unanswered'] ?? 0)
      <p style="font-size:13px;margin:10px 0 0">Interaksi belum dibalas: <b>{{ $s['inbox']['unanswered'] }}</b></p>
    @endif
    @if ($s['top_post'])
      <p style="font-size:13px;margin:10px 0 0">Konten terbaik: <b>{{ $s['top_post']['format_label'] }}</b> · ER {{ $n($s['top_post']['engagement_rate'], '%') }}
        @if ($s['top_post']['permalink']) · <a href="{{ $s['top_post']['permalink'] }}" style="color:#c2620a">lihat</a>@endif</p>
    @endif
    @if ($s['recommendations'])
      <p style="font-size:13px;margin:12px 0 4px;font-weight:bold">Rekomendasi</p>
      <ul style="margin:0;padding-left:18px;font-size:13px;line-height:1.5">
        @foreach ($s['recommendations'] as $r)<li><b>{{ $r['title'] }}</b> — {{ $r['detail'] }}</li>@endforeach
      </ul>
    @endif
  @endforeach
  <p style="margin:24px 0 0"><a href="{{ $appUrl }}" style="background:#ff922b;color:#21150b;padding:10px 16px;border-radius:8px;text-decoration:none;font-weight:bold;font-size:13px">Buka Command Center</a></p>
  <p style="margin:18px 0 0;color:#999;font-size:11px">Data resmi Instagram Graph API. Ubah penerima di menu Laporan &amp; Ekspor.</p>
</td></tr>
</table>
</body>
</html>
