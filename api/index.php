<?php
// =========================================================================
// KONFIGURASI DATABASE SUPABASE (SQL) & OTENTIKASI PHP
// =========================================================================
$SUPABASE_URL = 'https://rlyrpnziciobbvivnqcd.supabase.co';
$SUPABASE_KEY = 'sb_publishable_wDIDiZTshSVky8QszxuHeg_H3Dkj6U9';

$ADMIN_USER   = 'admin';
$ADMIN_PASS   = 'zalfa123';
$COOKIE_NAME  = 'zalfa_admin_session';
$COOKIE_TOKEN = hash('sha256', $ADMIN_USER . ':' . $ADMIN_PASS . ':zalfa_water_2026');

$isAdmin = (isset($_COOKIE[$COOKIE_NAME]) && hash_equals($COOKIE_TOKEN, $_COOKIE[$COOKIE_NAME]));

// Fungsi Helper cURL PHP untuk Komunikasi ke Database SQL Supabase
function supabaseQuery($method, $endpoint, $payload = null) {
    global $SUPABASE_URL, $SUPABASE_KEY;
    $ch = curl_init($SUPABASE_URL . '/rest/v1/' . $endpoint);
    $headers = [
        'apikey: ' . $SUPABASE_KEY,
        'Authorization: Bearer ' . $SUPABASE_KEY,
        'Content-Type: application/json',
        'Prefer: return=representation'
    ];
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    if ($payload !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    }
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'data' => json_decode($res, true)];
}

function h($str) {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

function formatRp($num) {
    return 'Rp ' . number_format((float)$num, 0, ',', '.');
}

function formatWaktu($iso) {
    if (!$iso) return '-';
    $ts = strtotime($iso);
    return $ts ? date('d M, H:i', $ts) : h($iso);
}

// Ambil Pengaturan Awal dari Database SQL
$setRes = supabaseQuery('GET', 'zalfa_settings?id=eq.1&select=*');
$settings = (!empty($setRes['data'][0])) ? $setRes['data'][0] : [
    'stok_galon' => 25,
    'harga_galon' => 5000,
    'not_ready_count' => 0,
    'is_open' => true
];
$isOpen = ($settings['is_open'] !== false);

// =========================================================================
// PROSES FORM SERVER-SIDE (PHP $_POST)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. Login & Logout Admin
    if ($action === 'login') {
        $u = trim($_POST['username'] ?? '');
        $p = trim($_POST['password'] ?? '');
        if ($u === $ADMIN_USER && $p === $ADMIN_PASS) {
            setcookie($COOKIE_NAME, $COOKIE_TOKEN, time() + 86400, '/');
            header('Location: /?view=admin&msg=Berhasil+masuk+ke+Dashboard+Admin');
            exit;
        } else {
            header('Location: /?login_err=1');
            exit;
        }
    }

    if ($action === 'logout') {
        setcookie($COOKIE_NAME, '', time() - 3600, '/');
        header('Location: /?msg=Sesi+admin+telah+dikunci');
        exit;
    }

    // 2. Pemesanan Mandiri Pelanggan
    if ($action === 'public_order') {
        if (!$isOpen) {
            header('Location: /?err=Depot+sedang+tutup+sementara');
            exit;
        }
        $nama    = trim($_POST['nama'] ?? '');
        $jumlah  = max(1, (int)($_POST['jumlah'] ?? 1));
        $alamat  = trim($_POST['alamat'] ?? '');
        $jarak   = max(0, (float)($_POST['jarak'] ?? 0));
        $payment = $_POST['payment_status'] ?? 'Belum Bayar';

        $layanan = ($jarak <= 3) ? 'Diantar Penjual' : 'Ambil Sendiri';
        $total   = $jumlah * (int)$settings['harga_galon'];
        $waktu   = date('Y-m-d\TH:i');

        supabaseQuery('POST', 'zalfa_orders', [[
            'channel'        => 'Web Portal (PHP)',
            'nama'           => $nama,
            'waktu'          => $waktu,
            'alamat'         => $alamat,
            'jumlah'         => $jumlah,
            'jarak'          => $jarak,
            'layanan'        => $layanan,
            'total_bayar'    => $total,
            'payment_status' => $payment,
            'order_status'   => 'Menunggu',
            'galon_kosong'   => $jumlah
        ]]);

        $newStock = max(0, (int)$settings['stok_galon'] - $jumlah);
        supabaseQuery('PATCH', 'zalfa_settings?id=eq.1', ['stok_galon' => $newStock]);

        header('Location: /?msg=Pesanan+berhasil+dicatat+ke+database+SQL#lacak-pesanan');
        exit;
    }

    // 3. Aksi Khusus Pengelola / Admin
    if ($isAdmin) {
        if ($action === 'admin_order') {
            $channel  = $_POST['channel'] ?? 'Pesan Online / WA';
            $nama     = trim($_POST['nama'] ?? '');
            $waktu    = $_POST['waktu'] ?? date('Y-m-d\TH:i');
            $alamat   = trim($_POST['alamat'] ?? '');
            $jumlah   = max(1, (int)($_POST['jumlah'] ?? 1));
            $jarak    = max(0, (float)($_POST['jarak'] ?? 0));
            $payment  = $_POST['payment_status'] ?? 'Belum Bayar';
            $kosong   = max(0, (int)($_POST['galon_kosong'] ?? 0));
            $saveCust = isset($_POST['save_regular']);

            $layanan = ($jarak <= 3) ? 'Diantar Penjual' : 'Ambil Sendiri';
            $total   = $jumlah * (int)$settings['harga_galon'];

            supabaseQuery('POST', 'zalfa_orders', [[
                'channel'        => $channel,
                'nama'           => $nama,
                'waktu'          => $waktu,
                'alamat'         => $alamat,
                'jumlah'         => $jumlah,
                'jarak'          => $jarak,
                'layanan'        => $layanan,
                'total_bayar'    => $total,
                'payment_status' => $payment,
                'order_status'   => 'Menunggu',
                'galon_kosong'   => $kosong
            ]]);

            $newStock = max(0, (int)$settings['stok_galon'] - $jumlah);
            supabaseQuery('PATCH', 'zalfa_settings?id=eq.1', ['stok_galon' => $newStock]);

            if ($saveCust && $nama !== '') {
                $cekCust = supabaseQuery('GET', 'zalfa_customers?nama=ilike.' . urlencode($nama));
                if (!empty($cekCust['data'][0])) {
                    $c = $cekCust['data'][0];
                    supabaseQuery('PATCH', 'zalfa_customers?id=eq.' . $c['id'], [
                        'saldo_titipan' => (int)$c['saldo_titipan'] + $kosong
                    ]);
                } else {
                    supabaseQuery('POST', 'zalfa_customers', [[
                        'nama' => $nama, 'hp' => '-', 'alamat' => $alamat,
                        'jarak' => $jarak, 'saldo_titipan' => $kosong
                    ]]);
                }
            }
            header('Location: /?view=admin&tab=pesanan&msg=Transaksi+kasir+berhasil+disimpan');
            exit;
        }

        if ($action === 'mark_paid') {
            $id = (int)$_POST['id'];
            supabaseQuery('PATCH', 'zalfa_orders?id=eq.' . $id, ['payment_status' => 'Lunas']);
            header('Location: /?view=admin&tab=antrean&msg=Pembayaran+ditandai+Lunas');
            exit;
        }

        if ($action === 'mark_done') {
            $id = (int)$_POST['id'];
            supabaseQuery('PATCH', 'zalfa_orders?id=eq.' . $id, [
                'order_status' => 'Selesai',
                'completed_at' => gmdate('Y-m-d\TH:i:s\Z')
            ]);
            header('Location: /?view=admin&tab=antrean&msg=Pesanan+ditandai+Selesai');
            exit;
        }

        if ($action === 'delete_order') {
            $id = (int)$_POST['id'];
            supabaseQuery('DELETE', 'zalfa_orders?id=eq.' . $id);
            header('Location: /?view=admin&tab=antrean&msg=Pesanan+dihapus');
            exit;
        }

        if ($action === 'add_customer') {
            $nama    = trim($_POST['nama'] ?? '');
            $hp      = trim($_POST['hp'] ?? '-') ?: '-';
            $alamat  = trim($_POST['alamat'] ?? '');
            $jarak   = (float)($_POST['jarak'] ?? 1.0);
            $titipan = max(0, (int)($_POST['saldo_titipan'] ?? 0));

            $ins = supabaseQuery('POST', 'zalfa_customers', [[
                'nama' => $nama, 'hp' => $hp, 'alamat' => $alamat,
                'jarak' => $jarak, 'saldo_titipan' => $titipan
            ]]);
            if ($titipan > 0 && !empty($ins['data'][0]['id'])) {
                supabaseQuery('POST', 'zalfa_titipan_logs', [[
                    'customer_id' => $ins['data'][0]['id'],
                    'tipe' => 'MASUK', 'qty' => $titipan, 'note' => 'Saldo titipan awal'
                ]]);
            }
            header('Location: /?view=admin&tab=pelanggan&msg=Pelanggan+tetap+ditambahkan');
            exit;
        }

        if ($action === 'mutasi_titipan') {
            $cid  = (int)$_POST['customer_id'];
            $tipe = $_POST['tipe'] ?? 'MASUK';
            $qty  = max(1, (int)($_POST['qty'] ?? 1));
            $note = trim($_POST['note'] ?? '') ?: ($tipe === 'MASUK' ? 'Titip galon kosong' : 'Tukar galon isi');

            $cRes = supabaseQuery('GET', 'zalfa_customers?id=eq.' . $cid);
            if (!empty($cRes['data'][0])) {
                $curr = (int)$cRes['data'][0]['saldo_titipan'];
                $next = ($tipe === 'MASUK') ? $curr + $qty : max(0, $curr - $qty);
                supabaseQuery('PATCH', 'zalfa_customers?id=eq.' . $cid, ['saldo_titipan' => $next]);
                supabaseQuery('POST', 'zalfa_titipan_logs', [[
                    'customer_id' => $cid, 'tipe' => $tipe, 'qty' => $qty, 'note' => $note
                ]]);
            }
            header('Location: /?view=admin&tab=pelanggan&msg=Mutasi+galon+kosong+dicatat');
            exit;
        }

        if ($action === 'restock') {
            $add = max(1, (int)($_POST['qty'] ?? 0));
            supabaseQuery('PATCH', 'zalfa_settings?id=eq.1', [
                'stok_galon' => (int)$settings['stok_galon'] + $add
            ]);
            header('Location: /?view=admin&tab=laporan&msg=Stok+galon+berhasil+ditambah');
            exit;
        }

        if ($action === 'update_price') {
            $price = max(1000, (int)($_POST['harga_galon'] ?? 5000));
            supabaseQuery('PATCH', 'zalfa_settings?id=eq.1', ['harga_galon' => $price]);
            header('Location: /?view=admin&tab=laporan&msg=Harga+per+galon+diperbarui');
            exit;
        }

        if ($action === 'toggle_store') {
            $nextOpen = !$isOpen;
            supabaseQuery('PATCH', 'zalfa_settings?id=eq.1', ['is_open' => $nextOpen]);
            $tab = $_POST['current_tab'] ?? 'laporan';
            $statusTxt = $nextOpen ? 'Depot+sekarang+BUKA' : 'Depot+sekarang+TUTUP';
            header("Location: /?view=admin&tab={$tab}&msg={$statusTxt}");
            exit;
        }

        if ($action === 'record_not_ready') {
            supabaseQuery('PATCH', 'zalfa_settings?id=eq.1', [
                'not_ready_count' => (int)$settings['not_ready_count'] + 1
            ]);
            header('Location: /?view=admin&tab=pesanan&msg=Kejadian+galon+belum+siap+dicatat');
            exit;
        }

        if ($action === 'load_sample') {
            $now = date('Y-m-d\TH:i');
            supabaseQuery('POST', 'zalfa_orders', [
                [
                    'channel' => 'Web Portal (PHP)', 'nama' => 'Ibu Siti Aminah', 'waktu' => $now,
                    'alamat' => 'Jl. Z.A. Pagar Alam No. 14', 'jumlah' => 2, 'jarak' => 1.2,
                    'layanan' => 'Diantar Penjual', 'total_bayar' => 10000,
                    'payment_status' => 'Lunas', 'order_status' => 'Selesai', 'galon_kosong' => 2
                ],
                [
                    'channel' => 'Datang Langsung', 'nama' => 'Pak Budi Santoso', 'waktu' => $now,
                    'alamat' => 'Jl. Pramuka Gg. Flamboyan', 'jumlah' => 3, 'jarak' => 4.5,
                    'layanan' => 'Ambil Sendiri', 'total_bayar' => 15000,
                    'payment_status' => 'Belum Bayar', 'order_status' => 'Menunggu', 'galon_kosong' => 3
                ]
            ]);
            header('Location: /?view=admin&tab=pesanan&msg=2+data+simulasi+ditambahkan');
            exit;
        }

        if ($action === 'reset_orders') {
            supabaseQuery('DELETE', 'zalfa_orders?id=neq.0');
            header('Location: /?view=admin&tab=laporan&msg=Riwayat+pesanan+dikosongkan');
            exit;
        }
    }
}

// =========================================================================
// AMBIL DATA TERBARU DARI SQL UNTUK DITAMPILKAN KE HALAMAN (READ)
// =========================================================================
$ordersRes = supabaseQuery('GET', 'zalfa_orders?select=*&order=id.desc');
$orders    = $ordersRes['data'] ?? [];

$custRes   = supabaseQuery('GET', 'zalfa_customers?select=*&order=nama.asc');
$customers = $custRes['data'] ?? [];

$view       = ($_GET['view'] ?? 'portal');
$activeTab  = ($_GET['tab'] ?? 'pesanan');
$searchPub  = trim($_GET['cari'] ?? '');
$searchAdm  = trim($_GET['q'] ?? '');
$filterAdm  = ($_GET['status'] ?? 'ALL');
$flashMsg   = $_GET['msg'] ?? '';
$flashErr   = $_GET['err'] ?? '';
$loginErr   = isset($_GET['login_err']);

// Hitung KPI Laporan di PHP
$revenue = 0; $unpaidTotal = 0; $totalSold = 0;
$deliveryCount = 0; $pickupCount = 0; $doneTx = 0; $pendingTx = 0;

foreach ($orders as $o) {
    if (($o['payment_status'] ?? '') === 'Lunas') $revenue += (int)$o['total_bayar'];
    else $unpaidTotal += (int)$o['total_bayar'];

    $totalSold += (int)$o['jumlah'];
    if (($o['layanan'] ?? '') === 'Diantar Penjual') $deliveryCount += (int)$o['jumlah'];
    else $pickupCount += (int)$o['jumlah'];

    if (($o['order_status'] ?? '') === 'Selesai') $doneTx++;
    else $pendingTx++;
}
$totalTitipan = array_sum(array_column($customers, 'saldo_titipan'));
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Depot Air Minum Zalfa (PHP &amp; SQL) — Segar &amp; Higienis</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    html, body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #0f172a; color: #0f172a; overflow-x: hidden; }
    .glass-nav { background: rgba(255, 255, 255, 0.92); backdrop-filter: blur(12px); }
    @media print { .no-print { display: none !important; } html, body { background-color: #fff; } }
  </style>
</head>
<body class="min-h-screen flex flex-col antialiased selection:bg-sky-600 selection:text-white">

  <!-- Notifikasi PHP Flash Message -->
  <?php if ($flashMsg || $flashErr): ?>
    <div id="php-toast" class="fixed bottom-5 right-5 z-50 px-4 py-3 rounded-xl shadow-lg text-xs font-bold text-white <?= $flashErr ? 'bg-rose-600' : 'bg-slate-900' ?>">
      <?= h($flashErr ?: $flashMsg) ?>
    </div>
    <script>setTimeout(() => { const t = document.getElementById('php-toast'); if (t) t.remove(); }, 3500);</script>
  <?php endif; ?>

  <!-- NAVBAR UTAMA -->
  <header class="glass-nav border-b border-slate-200/80 sticky top-0 z-40 no-print">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
      <a href="/?view=portal" class="flex items-center gap-3 group">
        <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-sky-500 to-blue-700 flex items-center justify-center text-white shadow-md">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
        </div>
        <div>
          <span class="text-base sm:text-lg font-extrabold tracking-tight text-slate-900 block leading-none">Zalfa Water</span>
          <span class="text-[11px] font-medium text-sky-600 block mt-0.5">Sistem PHP <?= phpversion() ?> &amp; PostgreSQL</span>
        </div>
      </a>

      <?php if ($view !== 'admin'): ?>
      <nav class="hidden md:flex items-center gap-7 text-sm font-semibold text-slate-600">
        <a href="#beranda" class="hover:text-sky-600 transition">Beranda</a>
        <a href="#keunggulan" class="hover:text-sky-600 transition">Layanan &amp; Tarif</a>
        <a href="#pesan-galon" class="hover:text-sky-600 transition">Pesan Online</a>
        <a href="#lacak-pesanan" class="hover:text-sky-600 transition">Lacak Pesanan</a>
      </nav>
      <?php endif; ?>

      <div class="flex items-center gap-2.5">
        <span class="hidden sm:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold border <?= $isOpen ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-rose-50 border-rose-200 text-rose-700' ?>">
          <span class="w-2 h-2 rounded-full <?= $isOpen ? 'bg-emerald-500 animate-pulse' : 'bg-rose-500' ?>"></span>
          <?= $isOpen ? 'Buka' : 'Tutup' ?> &bull; Stok: <?= (int)$settings['stok_galon'] ?>
        </span>

        <?php if ($view === 'admin' && $isAdmin): ?>
          <a href="/?view=portal" class="px-4 py-2 rounded-xl bg-sky-50 hover:bg-sky-100 text-sky-700 border border-sky-200 text-xs font-bold transition">&larr; Halaman Pelanggan</a>
        <?php elseif ($isAdmin): ?>
          <a href="/?view=admin" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">Buka Dashboard Admin</a>
        <?php else: ?>
          <button type="button" onclick="document.getElementById('auth-modal').classList.remove('hidden')" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition cursor-pointer">
            Login Kasir / Admin
          </button>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <main class="flex-1 bg-slate-50">

  <?php if ($view === 'admin' && $isAdmin): ?>
    <!-- =================================================================== -->
    <!-- TAMPILAN ADMIN / KASIR (SERVER-SIDE PHP)                            -->
    <!-- =================================================================== -->
    <div class="max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6">
      <div class="bg-white rounded-2xl border border-slate-200 p-4 mb-6 flex flex-wrap items-center justify-between gap-4 shadow-xs no-print">
        <div class="flex flex-wrap items-center gap-1.5">
          <a href="/?view=admin&tab=pesanan" class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition <?= $activeTab === 'pesanan' ? 'bg-sky-600 text-white' : 'text-slate-600 hover:bg-slate-100' ?>">+ Input Pesanan Kasir</a>
          <a href="/?view=admin&tab=antrean" class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition flex items-center gap-2 <?= $activeTab === 'antrean' ? 'bg-sky-600 text-white' : 'text-slate-600 hover:bg-slate-100' ?>">
            Status &amp; Pembayaran
            <span class="px-2 py-0.5 text-xs rounded-full bg-amber-100 text-amber-800 font-extrabold"><?= $pendingTx ?></span>
          </a>
          <a href="/?view=admin&tab=pelanggan" class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition <?= $activeTab === 'pelanggan' ? 'bg-sky-600 text-white' : 'text-slate-600 hover:bg-slate-100' ?>">Pelanggan &amp; Titipan</a>
          <a href="/?view=admin&tab=laporan" class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition <?= $activeTab === 'laporan' ? 'bg-sky-600 text-white' : 'text-slate-600 hover:bg-slate-100' ?>">Rekap &amp; Pengaturan</a>
        </div>

        <div class="flex items-center gap-2">
          <form method="POST" class="inline">
            <input type="hidden" name="action" value="toggle_store">
            <input type="hidden" name="current_tab" value="<?= h($activeTab) ?>">
            <button type="submit" class="px-3.5 py-2 rounded-xl border text-xs font-bold transition flex items-center gap-2 cursor-pointer <?= $isOpen ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-100 text-rose-800 border-rose-300' ?>">
              <span class="w-2 h-2 rounded-full <?= $isOpen ? 'bg-emerald-500' : 'bg-rose-600' ?>"></span>
              Status: <?= $isOpen ? 'BUKA (Klik Tutup)' : 'TUTUP (Klik Buka)' ?>
            </button>
          </form>
          <form method="POST" class="inline">
            <input type="hidden" name="action" value="logout">
            <button type="submit" class="px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold cursor-pointer">Keluar Sesi</button>
          </form>
        </div>
      </div>

      <?php if ((int)$settings['stok_galon'] < 10): ?>
      <div class="mb-6 p-4 rounded-2xl bg-amber-50 border border-amber-200 flex items-center justify-between gap-3 no-print">
        <div>
          <p class="text-sm font-bold text-amber-900">Peringatan: Stok Galon Siap Jual Menipis (&lt; 10 Galon)</p>
          <p class="text-xs text-amber-700">Segera lakukan restock pengisian galon di menu Rekap &amp; Pengaturan.</p>
        </div>
        <a href="/?view=admin&tab=laporan" class="px-4 py-2 rounded-xl bg-amber-600 text-white text-xs font-bold">Catat Restock</a>
      </div>
      <?php endif; ?>

      <!-- TAB 1: INPUT PESANAN KASIR -->
      <?php if ($activeTab === 'pesanan'): ?>
      <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 p-6 shadow-xs">
          <div class="flex items-center justify-between mb-5 pb-4 border-b border-slate-100">
            <div>
              <h2 class="text-lg font-extrabold text-slate-900">Pencatatan Pesanan (PHP Backend)</h2>
              <p class="text-xs text-slate-500">Data dikirim via metode HTTP POST ke server PHP &amp; disimpan ke SQL</p>
            </div>
            <span class="text-xs font-bold px-3 py-1.5 rounded-xl bg-sky-50 text-sky-800 border border-sky-200">Stok: <strong><?= (int)$settings['stok_galon'] ?></strong> Galon</span>
          </div>

          <form method="POST" class="space-y-4">
            <input type="hidden" name="action" value="admin_order">
            <div class="grid grid-cols-2 gap-3">
              <label class="cursor-pointer">
                <input type="radio" name="channel" value="Pesan Online / WA" class="peer sr-only" checked>
                <div class="p-3 rounded-xl border border-slate-200 peer-checked:border-sky-600 peer-checked:bg-sky-50 text-xs font-bold text-center">Pesan Online / WA</div>
              </label>
              <label class="cursor-pointer">
                <input type="radio" name="channel" value="Datang Langsung" class="peer sr-only">
                <div class="p-3 rounded-xl border border-slate-200 peer-checked:border-sky-600 peer-checked:bg-sky-50 text-xs font-bold text-center">Datang Langsung</div>
              </label>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Pelanggan *</label>
                <input type="text" name="nama" required placeholder="Contoh: Ibu Siti Aminah" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm outline-none">
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Waktu Pemesanan *</label>
                <input type="datetime-local" name="waktu" value="<?= date('Y-m-d\TH:i') ?>" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm outline-none">
              </div>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">Alamat Lengkap *</label>
              <textarea name="alamat" rows="2" required placeholder="Alamat lengkap pelanggan" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm outline-none"></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Jumlah Galon *</label>
                <input type="number" name="jumlah" min="1" max="100" value="1" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-extrabold outline-none">
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Jarak dari Depot (km) * (&le; 3 km Diantar)</label>
                <input type="number" name="jarak" step="0.1" min="0" value="1.5" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-extrabold outline-none">
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Status Pembayaran</label>
                <select name="payment_status" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-semibold bg-white">
                  <option value="Belum Bayar">Belum Bayar (COD)</option>
                  <option value="Lunas">Lunas (Tunai / Transfer)</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Galon Kosong Diterima/Dititip</label>
                <input type="number" name="galon_kosong" min="0" value="1" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-bold outline-none">
              </div>
            </div>

            <div class="flex items-center gap-2">
              <input type="checkbox" id="save_reg" name="save_regular" class="w-4 h-4 rounded text-sky-600">
              <label for="save_reg" class="text-xs text-slate-600 font-semibold cursor-pointer">Simpan ke Pelanggan Tetap &amp; perbarui saldo titipan</label>
            </div>

            <button type="submit" class="w-full py-3.5 px-5 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-bold text-sm shadow-sm cursor-pointer">Simpan Data Pesanan (PHP)</button>
          </form>
        </div>

        <div class="lg:col-span-5 flex flex-col gap-5">
          <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs flex-1">
            <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
              <div>
                <h3 class="text-base font-extrabold text-slate-900">Pesanan Terbaru</h3>
                <p class="text-xs text-slate-500">Query SQL: SELECT * FROM zalfa_orders</p>
              </div>
              <form method="POST">
                <input type="hidden" name="action" value="load_sample">
                <button type="submit" class="text-xs font-bold text-sky-700 bg-sky-50 hover:bg-sky-100 px-3 py-1.5 rounded-lg cursor-pointer">+ Data Simulasi</button>
              </form>
            </div>
            <div class="space-y-3 max-h-[400px] overflow-y-auto pr-1">
              <?php foreach (array_slice($orders, 0, 6) as $o): ?>
                <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/60 flex items-center justify-between gap-3">
                  <div>
                    <div class="flex items-center gap-2">
                      <span class="text-xs font-extrabold text-slate-900"><?= h($o['nama']) ?></span>
                      <span class="text-[10px] px-2 py-0.5 rounded font-bold <?= $o['layanan'] === 'Diantar Penjual' ? 'bg-sky-100 text-sky-800' : 'bg-amber-100 text-amber-800' ?>"><?= h($o['layanan']) ?> (<?= h($o['jarak']) ?> km)</span>
                    </div>
                    <p class="text-[11px] text-slate-500 mt-0.5"><?= (int)$o['jumlah'] ?> Galon &bull; <?= formatRp($o['total_bayar']) ?></p>
                  </div>
                  <span class="text-[10px] font-extrabold px-2.5 py-1 rounded-full <?= $o['order_status'] === 'Selesai' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' ?>"><?= h($o['order_status']) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs flex items-center justify-between gap-3">
            <div>
              <p class="text-xs font-bold text-slate-800">Log Galon Belum Siap (&gt; 3 km)</p>
              <p class="text-[11px] text-slate-500 mt-0.5">Tercatat <strong class="text-rose-600"><?= (int)$settings['not_ready_count'] ?> kali</strong> kejadian</p>
            </div>
            <form method="POST">
              <input type="hidden" name="action" value="record_not_ready">
              <button type="submit" class="px-3 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold cursor-pointer">+ Catat Kejadian</button>
            </form>
          </div>
        </div>
      </section>

      <!-- TAB 2: STATUS & PEMBAYARAN -->
      <?php elseif ($activeTab === 'antrean'): ?>
      <section class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-5 border-b border-slate-100">
          <div>
            <h2 class="text-lg font-extrabold text-slate-900">Manajemen Antrean &amp; Pembayaran</h2>
            <p class="text-xs text-slate-500">Filter dan pembaruan status diproses langsung oleh PHP</p>
          </div>
          <form method="GET" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="view" value="admin">
            <input type="hidden" name="tab" value="antrean">
            <input type="text" name="q" value="<?= h($searchAdm) ?>" placeholder="Cari nama / alamat..." class="px-3.5 py-2 rounded-xl border border-slate-300 text-xs outline-none">
            <select name="status" class="px-3.5 py-2 rounded-xl border border-slate-300 text-xs font-semibold bg-white">
              <option value="ALL" <?= $filterAdm === 'ALL' ? 'selected' : '' ?>>Semua Status</option>
              <option value="PENDING" <?= $filterAdm === 'PENDING' ? 'selected' : '' ?>>Belum Selesai</option>
              <option value="UNPAID" <?= $filterAdm === 'UNPAID' ? 'selected' : '' ?>>Belum Bayar</option>
              <option value="DONE" <?= $filterAdm === 'DONE' ? 'selected' : '' ?>>Selesai</option>
            </select>
            <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold cursor-pointer">Filter</button>
          </form>
        </div>

        <div class="overflow-x-auto mt-4">
          <table class="w-full text-left border-collapse">
            <thead>
              <tr class="border-b border-slate-200 text-[11px] font-extrabold uppercase text-slate-500 bg-slate-50">
                <th class="py-3 px-3.5">Waktu</th>
                <th class="py-3 px-3.5">Pelanggan &amp; Alamat</th>
                <th class="py-3 px-3.5 text-center">Jml</th>
                <th class="py-3 px-3.5">Layanan</th>
                <th class="py-3 px-3.5">Pembayaran</th>
                <th class="py-3 px-3.5">Status</th>
                <th class="py-3 px-3.5 text-right">Aksi PHP</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-sm">
              <?php foreach ($orders as $o):
                if ($searchAdm !== '' && stripos($o['nama'] . ' ' . $o['alamat'], $searchAdm) === false) continue;
                if ($filterAdm === 'PENDING' && $o['order_status'] === 'Selesai') continue;
                if ($filterAdm === 'UNPAID' && $o['payment_status'] === 'Lunas') continue;
                if ($filterAdm === 'DONE' && $o['order_status'] !== 'Selesai') continue;
              ?>
              <tr class="hover:bg-slate-50/80">
                <td class="py-3.5 px-3.5 text-xs whitespace-nowrap font-bold text-slate-800"><?= formatWaktu($o['waktu']) ?></td>
                <td class="py-3.5 px-3.5">
                  <div class="text-xs font-extrabold text-slate-900"><?= h($o['nama']) ?></div>
                  <div class="text-[11px] text-slate-500 max-w-xs truncate"><?= h($o['alamat']) ?></div>
                </td>
                <td class="py-3.5 px-3.5 text-center font-extrabold text-xs"><?= (int)$o['jumlah'] ?></td>
                <td class="py-3.5 px-3.5 text-xs">
                  <span class="px-2 py-0.5 rounded text-[11px] font-bold <?= $o['layanan'] === 'Diantar Penjual' ? 'bg-sky-50 text-sky-700 border border-sky-200' : 'bg-amber-50 text-amber-700 border border-amber-200' ?>"><?= h($o['layanan']) ?> (<?= h($o['jarak']) ?> km)</span>
                </td>
                <td class="py-3.5 px-3.5 text-xs">
                  <div class="font-extrabold"><?= formatRp($o['total_bayar']) ?></div>
                  <span class="inline-block mt-0.5 text-[10px] font-extrabold px-2 py-0.5 rounded-full <?= $o['payment_status'] === 'Lunas' ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' ?>"><?= h($o['payment_status']) ?></span>
                </td>
                <td class="py-3.5 px-3.5 text-xs">
                  <span class="px-2.5 py-1 rounded-full text-[11px] font-extrabold <?= $o['order_status'] === 'Selesai' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' ?>"><?= h($o['order_status']) ?></span>
                </td>
                <td class="py-3.5 px-3.5 text-right whitespace-nowrap space-x-1">
                  <?php if ($o['payment_status'] !== 'Lunas'): ?>
                    <form method="POST" class="inline"><input type="hidden" name="action" value="mark_paid"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>"><button type="submit" class="px-2.5 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-bold cursor-pointer">Lunasi</button></form>
                  <?php endif; ?>
                  <?php if ($o['order_status'] !== 'Selesai'): ?>
                    <form method="POST" class="inline"><input type="hidden" name="action" value="mark_done"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>"><button type="submit" class="px-2.5 py-1.5 rounded-lg bg-sky-600 text-white text-[11px] font-bold cursor-pointer">Selesaikan</button></form>
                  <?php endif; ?>
                  <form method="POST" class="inline" onsubmit="return confirm('Hapus pesanan ini?')"><input type="hidden" name="action" value="delete_order"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>"><button type="submit" class="px-2 py-1.5 text-slate-400 hover:text-rose-600 text-xs font-bold cursor-pointer">&times;</button></form>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>

      <!-- TAB 3: PELANGGAN TETAP -->
      <?php elseif ($activeTab === 'pelanggan'): ?>
      <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-4 bg-white rounded-2xl border border-slate-200 p-6 shadow-xs self-start">
          <h3 class="text-base font-extrabold text-slate-900">Tambah Pelanggan Tetap</h3>
          <form method="POST" class="space-y-3.5 mt-4">
            <input type="hidden" name="action" value="add_customer">
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1">Nama Pelanggan *</label>
              <input type="text" name="nama" required class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1">No. HP / WhatsApp</label>
              <input type="text" name="hp" placeholder="08xxxxxxxxxx" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1">Alamat Lengkap *</label>
              <textarea name="alamat" rows="2" required class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm"></textarea>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Jarak (km)</label>
                <input type="number" name="jarak" step="0.1" min="0" value="1.0" required class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm font-bold">
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Titipan Awal</label>
                <input type="number" name="saldo_titipan" min="0" value="0" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm font-bold">
              </div>
            </div>
            <button type="submit" class="w-full py-2.5 px-4 rounded-xl bg-sky-600 text-white text-sm font-bold cursor-pointer">Simpan Pelanggan</button>
          </form>
        </div>

        <div class="lg:col-span-8 bg-white rounded-2xl border border-slate-200 p-6 shadow-xs">
          <div class="flex items-center justify-between pb-4 border-b border-slate-100">
            <h3 class="text-base font-extrabold text-slate-900">Database Pelanggan &amp; Mutasi Titipan Galon</h3>
            <span class="px-3.5 py-1.5 rounded-xl bg-indigo-50 border border-indigo-200 text-xs font-extrabold text-indigo-900">Total Titipan: <?= (int)$totalTitipan ?> Galon</span>
          </div>
          <div class="overflow-x-auto mt-4">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="border-b border-slate-200 text-[11px] font-extrabold uppercase text-slate-500 bg-slate-50">
                  <th class="py-3 px-3.5">Pelanggan</th>
                  <th class="py-3 px-3.5 text-center">Saldo Titipan</th>
                  <th class="py-3 px-3.5 text-right">Catat Mutasi Langsung</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 text-sm">
                <?php foreach ($customers as $c): ?>
                <tr>
                  <td class="py-3.5 px-3.5">
                    <div class="text-xs font-extrabold text-slate-900"><?= h($c['nama']) ?> (<?= h($c['hp']) ?>)</div>
                    <div class="text-[11px] text-slate-500"><?= h($c['alamat']) ?> &bull; <?= h($c['jarak']) ?> km</div>
                  </td>
                  <td class="py-3.5 px-3.5 text-center">
                    <span class="px-3 py-1 rounded-full text-xs font-extrabold bg-indigo-50 text-indigo-700 border border-indigo-200"><?= (int)$c['saldo_titipan'] ?> Galon</span>
                  </td>
                  <td class="py-3.5 px-3.5 text-right">
                    <form method="POST" class="inline-flex items-center gap-1.5">
                      <input type="hidden" name="action" value="mutasi_titipan">
                      <input type="hidden" name="customer_id" value="<?= (int)$c['id'] ?>">
                      <select name="tipe" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[11px] font-bold bg-white">
                        <option value="MASUK">+ Titip</option>
                        <option value="KELUAR">- Ambil</option>
                      </select>
                      <input type="number" name="qty" min="1" value="1" class="w-14 px-2 py-1.5 rounded-lg border border-slate-300 text-[11px] font-bold text-center">
                      <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white text-[11px] font-bold cursor-pointer">Simpan</button>
                    </form>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- TAB 4: LAPORAN & PENGATURAN -->
      <?php elseif ($activeTab === 'laporan'): ?>
      <section class="space-y-6">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs">
            <span class="text-xs font-semibold text-slate-500">Pendapatan Lunas</span>
            <p class="text-2xl font-extrabold text-emerald-600 mt-1"><?= formatRp($revenue) ?></p>
            <p class="text-xs text-amber-600 font-semibold mt-1">Belum Bayar: <?= formatRp($unpaidTotal) ?></p>
          </div>
          <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs">
            <span class="text-xs font-semibold text-slate-500">Total Galon Terjual</span>
            <p class="text-2xl font-extrabold text-slate-900 mt-1"><?= $totalSold ?> Galon</p>
            <p class="text-xs text-slate-500 mt-1"><?= $deliveryCount ?> Diantar &bull; <?= $pickupCount ?> Ambil</p>
          </div>
          <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs">
            <span class="text-xs font-semibold text-slate-500">Sisa Stok Galon Isi</span>
            <p class="text-2xl font-extrabold text-sky-600 mt-1"><?= (int)$settings['stok_galon'] ?> Galon</p>
            <p class="text-xs text-slate-500 mt-1">Batas aman: 10 galon</p>
          </div>
          <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs">
            <span class="text-xs font-semibold text-slate-500">Total Transaksi</span>
            <p class="text-2xl font-extrabold text-slate-900 mt-1"><?= count($orders) ?> Pesanan</p>
            <p class="text-xs text-slate-500 mt-1"><?= $doneTx ?> Selesai &bull; <?= $pendingTx ?> Proses</p>
          </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 no-print">
          <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-5">
            <h3 class="text-base font-extrabold text-slate-900">Restock Galon &amp; Harga Jual</h3>
            <form method="POST" class="space-y-2.5">
              <input type="hidden" name="action" value="restock">
              <label class="block text-xs font-bold text-slate-700">Tambah Stok Galon Siap Jual</label>
              <div class="flex gap-2">
                <input type="number" name="qty" min="1" value="20" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-extrabold">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-sky-600 text-white text-xs font-bold shrink-0 cursor-pointer">+ Tambah Stok</button>
              </div>
            </form>
            <hr class="border-slate-100">
            <form method="POST" class="space-y-2.5">
              <input type="hidden" name="action" value="update_price">
              <label class="block text-xs font-bold text-slate-700">Harga Jual per Galon (Rp)</label>
              <div class="flex gap-2">
                <input type="number" name="harga_galon" min="1000" step="500" value="<?= (int)$settings['harga_galon'] ?>" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-extrabold">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-slate-900 text-white text-xs font-bold shrink-0 cursor-pointer">Simpan Harga</button>
              </div>
            </form>
          </div>

          <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 p-6 shadow-xs flex flex-col justify-between space-y-5">
            <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
              <div>
                <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Status Operasional Toko</span>
                <h4 class="text-base font-extrabold mt-0.5 <?= $isOpen ? 'text-emerald-700' : 'text-rose-600' ?>">Depot Sedang <?= $isOpen ? 'BUKA' : 'TUTUP' ?></h4>
                <p class="text-xs text-slate-600 mt-0.5"><?= $isOpen ? 'Pelanggan dapat membuat pesanan online.' : 'Formulir pemesanan pelanggan dikunci sementara.' ?></p>
              </div>
              <form method="POST">
                <input type="hidden" name="action" value="toggle_store">
                <input type="hidden" name="current_tab" value="laporan">
                <button type="submit" class="px-5 py-2.5 rounded-xl text-white text-xs font-bold shadow-xs cursor-pointer <?= $isOpen ? 'bg-rose-600 hover:bg-rose-700' : 'bg-emerald-600 hover:bg-emerald-700' ?>">
                  <?= $isOpen ? 'Tutup Depot Sekarang' : 'Buka Depot Sekarang' ?>
                </button>
              </form>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-slate-100">
              <button type="button" onclick="window.print()" class="px-4 py-2.5 rounded-xl bg-emerald-600 text-white text-xs font-bold cursor-pointer">Cetak Laporan PDF / Printer</button>
              <form method="POST" onsubmit="return confirm('Kosongkan seluruh riwayat pesanan?')">
                <input type="hidden" name="action" value="reset_orders">
                <button type="submit" class="px-4 py-2.5 rounded-xl bg-rose-50 text-rose-700 border border-rose-200 text-xs font-bold cursor-pointer">Kosongkan Riwayat Pesanan</button>
              </form>
            </div>
          </div>
        </div>
      </section>
      <?php endif; ?>
    </div>

  <?php else: ?>
    <!-- =================================================================== -->
    <!-- TAMPILAN PORTAL PELANGGAN                                           -->
    <!-- =================================================================== -->
    <?php if (!$isOpen): ?>
      <div class="bg-rose-600 text-white py-3 px-4 text-center text-xs sm:text-sm font-bold">
        Mohon maaf, Depot Air Minum Zalfa sedang <strong>TUTUP SEMENTARA</strong>. Pemesanan online akan dibuka kembali saat operasional aktif.
      </div>
    <?php endif; ?>

    <section id="beranda" class="bg-gradient-to-b from-sky-50 via-white to-slate-50 pt-10 pb-16 sm:pt-16 sm:pb-20 border-b border-slate-200/70">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
        <div class="lg:col-span-7 space-y-6">
          <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-sky-100/80 border border-sky-200 text-sky-800 text-xs font-bold">
            <span class="w-2 h-2 rounded-full bg-sky-600"></span>
            Higienis &bull; Sterilisasi UV &amp; Ozon &bull; Antar Cepat &le; 3 km
          </div>
          <h1 class="text-3xl sm:text-5xl font-extrabold text-slate-900 tracking-tight leading-[1.15]">
            Air Minum Isi Ulang Segar Langsung ke <span class="text-transparent bg-clip-text bg-gradient-to-r from-sky-600 to-blue-700">Depan Pintu Anda.</span>
          </h1>
          <p class="text-sm sm:text-base text-slate-600 max-w-2xl leading-relaxed">
            Pesan galon isi ulang kini lebih mudah tanpa perlu antre. Sistem berbasis PHP &amp; SQL kami otomatis menghitung biaya, memantau ketersediaan stok galon secara <em>real-time</em>, dan menjadwalkan pengantaran kurir untuk radius hingga 3 km.
          </p>
          <div class="flex flex-wrap items-center gap-3 pt-1">
            <a href="#pesan-galon" class="px-6 py-3.5 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-sm font-bold shadow-lg shadow-sky-600/25 transition">Pesan Galon Sekarang &rarr;</a>
            <a href="#lacak-pesanan" class="px-6 py-3.5 rounded-xl bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 text-sm font-bold transition">Cek Status Pesanan</a>
          </div>
          <div class="grid grid-cols-3 gap-4 pt-4 border-t border-slate-200/80 max-w-lg">
            <div>
              <p class="text-xl sm:text-2xl font-extrabold text-slate-900"><?= formatRp($settings['harga_galon']) ?></p>
              <p class="text-xs text-slate-500 font-medium">Harga / Galon 19L</p>
            </div>
            <div>
              <p class="text-xl sm:text-2xl font-extrabold text-sky-600">&le; 3 km</p>
              <p class="text-xs text-slate-500 font-medium">Gratis Layanan Antar</p>
            </div>
            <div>
              <p class="text-xl sm:text-2xl font-extrabold text-emerald-600"><?= (int)$settings['stok_galon'] ?> Galon</p>
              <p class="text-xs text-slate-500 font-medium">Stok Siap Kirim</p>
            </div>
          </div>
        </div>

        <div class="lg:col-span-5">
          <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-7 shadow-xl shadow-slate-200/60 space-y-5">
            <div class="flex items-center justify-between">
              <span class="text-xs font-extrabold uppercase tracking-wider text-sky-700 bg-sky-50 px-3 py-1 rounded-lg">Info Operasional Depot</span>
              <span class="text-xs font-bold flex items-center gap-1.5 <?= $isOpen ? 'text-emerald-600' : 'text-rose-600' ?>">
                <span class="w-2 h-2 rounded-full <?= $isOpen ? 'bg-emerald-500' : 'bg-rose-500' ?>"></span>
                <?= $isOpen ? 'Buka Hari Ini' : 'Tutup Sementara' ?>
              </span>
            </div>
            <div class="space-y-3.5">
              <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 flex items-start gap-3.5">
                <div class="w-10 h-10 rounded-xl bg-sky-600 text-white flex items-center justify-center shrink-0 font-bold text-sm">1</div>
                <div>
                  <h3 class="text-sm font-bold text-slate-900">Radius &le; 3 km: Diantar Kurir</h3>
                  <p class="text-xs text-slate-600 mt-0.5">Pesanan dalam jarak 3 km otomatis dijadwalkan untuk pengantaran kurir Zalfa Water.</p>
                </div>
              </div>
              <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 flex items-start gap-3.5">
                <div class="w-10 h-10 rounded-xl bg-amber-500 text-white flex items-center justify-center shrink-0 font-bold text-sm">2</div>
                <div>
                  <h3 class="text-sm font-bold text-slate-900">Radius &gt; 3 km: Ambil di Depot</h3>
                  <p class="text-xs text-slate-600 mt-0.5">Pelanggan di luar 3 km dapat memesan lebih dulu agar galon disiapkan sebelum datang.</p>
                </div>
              </div>
              <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 flex items-start gap-3.5">
                <div class="w-10 h-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center shrink-0 font-bold text-sm">3</div>
                <div>
                  <h3 class="text-sm font-bold text-slate-900">Titipan Galon Kosong Tercatat</h3>
                  <p class="text-xs text-slate-600 mt-0.5">Pelanggan tetap memiliki catatan saldo digital untuk jaminan galon kosong.</p>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- Keunggulan -->
    <section id="keunggulan" class="py-14 bg-white border-b border-slate-200/70">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center max-w-2xl mx-auto mb-10">
          <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900">Standar Layanan &amp; Kualitas Sistem</h2>
          <p class="text-xs sm:text-sm text-slate-500 mt-2">Arsitektur Client-Server berbasis PHP &amp; SQL Cloud untuk keandalan data.</p>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
          <div class="p-6 rounded-2xl bg-slate-50 border border-slate-200/80">
            <h3 class="text-base font-bold text-slate-900">Filtrasi Higienis 8 Tahap</h3>
            <p class="text-xs text-slate-600 mt-1.5 leading-relaxed">Proses penyaringan berstandar kesehatan dengan sterilisasi sinar UV dan ozon untuk menjaga kesegaran setiap tetes air.</p>
          </div>
          <div class="p-6 rounded-2xl bg-slate-50 border border-slate-200/80">
            <h3 class="text-base font-bold text-slate-900">Pemrosesan Server-Side PHP</h3>
            <p class="text-xs text-slate-600 mt-1.5 leading-relaxed">Validasi transaksi, perhitungan tarif, dan mutasi stok diproses aman di sisi server menggunakan PHP dan database SQL.</p>
          </div>
          <div class="p-6 rounded-2xl bg-slate-50 border border-slate-200/80">
            <h3 class="text-base font-bold text-slate-900">Pelacakan Transparan</h3>
            <p class="text-xs text-slate-600 mt-1.5 leading-relaxed">Pantau status pesanan Anda kapan saja—mulai dari antrean pengisian, proses pengantaran, hingga konfirmasi pelunasan.</p>
          </div>
        </div>
      </div>
    </section>

    <!-- Form Pemesanan & Lacak Pesanan -->
    <section id="pesan-galon" class="py-12 bg-slate-50">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
        <div class="lg:col-span-7 bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 shadow-sm">
          <div class="mb-6 pb-4 border-b border-slate-100 flex items-center justify-between">
            <div>
              <span class="text-xs font-bold text-sky-600 uppercase tracking-wider">Formulir Pemesanan</span>
              <h2 class="text-xl sm:text-2xl font-extrabold text-slate-900 mt-0.5">Pesan Isi Ulang Galon</h2>
            </div>
            <span class="px-3 py-1.5 rounded-xl bg-sky-50 border border-sky-200 text-xs font-bold text-sky-800">Tersedia: <?= (int)$settings['stok_galon'] ?> Galon</span>
          </div>

          <form method="POST" class="space-y-4">
            <input type="hidden" name="action" value="public_order">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Lengkap Pemesan *</label>
                <input type="text" name="nama" required <?= !$isOpen ? 'disabled' : '' ?> placeholder="Contoh: Ibu Rina / Bapak Andi" class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm outline-none disabled:bg-slate-100">
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Jumlah Galon *</label>
                <input type="number" id="pub-jumlah" name="jumlah" min="1" max="50" value="1" required <?= !$isOpen ? 'disabled' : '' ?> oninput="updatePubPreview()" class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm font-extrabold outline-none disabled:bg-slate-100">
              </div>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">Alamat Pengantaran / Domisili *</label>
              <textarea name="alamat" rows="2" required <?= !$isOpen ? 'disabled' : '' ?> placeholder="Masukkan jalan, nomor rumah, atau patokan lokasi Anda" class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm outline-none disabled:bg-slate-100"></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Perkiraan Jarak dari Depot (km) *</label>
                <input type="number" id="pub-jarak" name="jarak" step="0.1" min="0" value="1.5" required <?= !$isOpen ? 'disabled' : '' ?> oninput="updatePubPreview()" class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm font-bold outline-none disabled:bg-slate-100">
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Metode Pembayaran</label>
                <select name="payment_status" <?= !$isOpen ? 'disabled' : '' ?> class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm font-medium bg-white disabled:bg-slate-100">
                  <option value="Belum Bayar">Bayar di Tempat (COD / Tunai)</option>
                  <option value="Lunas">Transfer / QRIS (Konfirmasi Kasir)</option>
                </select>
              </div>
            </div>

            <div id="pub-rule-box" class="p-4 rounded-2xl bg-sky-50 border border-sky-200 flex items-center justify-between gap-4">
              <div>
                <span id="pub-rule-badge" class="inline-block text-[11px] font-extrabold uppercase px-2.5 py-0.5 rounded-md bg-sky-200/80 text-sky-900">Jarak &le; 3 km &bull; Diantar Kurir</span>
                <p id="pub-rule-text" class="text-xs text-slate-700 font-medium mt-1">Pesanan Anda akan langsung diantar oleh kurir Zalfa Water ke alamat tujuan.</p>
              </div>
              <div class="text-right shrink-0">
                <span class="text-[11px] text-slate-500 block">Estimasi Total</span>
                <span id="pub-total-price" class="text-lg font-extrabold text-slate-900"><?= formatRp($settings['harga_galon']) ?></span>
              </div>
            </div>

            <button type="submit" <?= !$isOpen ? 'disabled' : '' ?> class="w-full py-3.5 px-6 rounded-xl bg-sky-600 hover:bg-sky-700 disabled:bg-slate-400 text-white font-bold text-sm shadow-md transition cursor-pointer">
              <?= $isOpen ? 'Kirim Pesanan Sekarang' : 'Pemesanan Ditutup Sementara' ?>
            </button>
          </form>
        </div>

        <div id="lacak-pesanan" class="lg:col-span-5 bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 shadow-sm">
          <div class="mb-5 pb-4 border-b border-slate-100">
            <span class="text-xs font-bold text-emerald-600 uppercase tracking-wider">Live Tracking SQL</span>
            <h2 class="text-xl font-extrabold text-slate-900 mt-0.5">Lacak Status Pesanan</h2>
            <p class="text-xs text-slate-500 mt-1">Cari nama pemesan untuk memeriksa progres pengantaran.</p>
          </div>

          <form method="GET" action="/#lacak-pesanan" class="mb-4 flex gap-2">
            <input type="text" name="cari" value="<?= h($searchPub) ?>" placeholder="Cari nama pemesan..." class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-xs font-medium outline-none">
            <button type="submit" class="px-4 py-2.5 rounded-xl bg-slate-900 text-white text-xs font-bold cursor-pointer">Cari</button>
          </form>

          <div class="space-y-3 max-h-[380px] overflow-y-auto pr-1">
            <?php
            $shown = 0;
            foreach ($orders as $o):
              if ($searchPub !== '' && stripos($o['nama'], $searchPub) === false) continue;
              if (++$shown > 8) break;
            ?>
            <div class="p-3.5 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-1.5">
              <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-extrabold text-slate-900"><?= h($o['nama']) ?></span>
                <span class="text-[10px] font-extrabold px-2.5 py-0.5 rounded-full <?= $o['order_status'] === 'Selesai' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' ?>">
                  <?= $o['order_status'] === 'Selesai' ? ($o['layanan'] === 'Diantar Penjual' ? 'Sudah Diantar' : 'Siap / Sudah Diambil') : 'Sedang Diproses' ?>
                </span>
              </div>
              <p class="text-[11px] text-slate-600"><?= (int)$o['jumlah'] ?> Galon &bull; <strong><?= formatRp($o['total_bayar']) ?></strong> (<?= h($o['payment_status']) ?>)</p>
              <div class="flex items-center justify-between text-[10px] text-slate-400 pt-1 border-t border-slate-200/70">
                <span><?= h($o['layanan']) ?> (<?= h($o['jarak']) ?> km)</span>
                <span><?= formatWaktu($o['waktu']) ?></span>
              </div>
            </div>
            <?php endforeach; ?>
            <?php if ($shown === 0): ?>
              <p class="text-xs text-slate-400 text-center py-8">Belum ada pesanan yang cocok.</p>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </section>
  <?php endif; ?>
  </main>

  <!-- FOOTER INFORMATIF -->
  <footer class="bg-slate-900 text-slate-300 border-t border-slate-800 no-print mt-auto">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
      <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
        <div class="space-y-3">
          <h3 class="text-base font-extrabold text-white">Zalfa Water</h3>
          <p class="text-xs text-slate-400 leading-relaxed">
            Depot Air Minum Isi Ulang RO &amp; Mineral dengan filtrasi 8 tahap, sterilisasi UV &amp; Ozon, serta layanan antar cepat radius &le; 3 km.
          </p>
        </div>
        <div class="space-y-2.5">
          <h4 class="text-xs font-extrabold uppercase tracking-wider text-white">Jam Operasional &amp; Tarif</h4>
          <ul class="space-y-1.5 text-xs text-slate-400">
            <li class="flex justify-between border-b border-slate-800 pb-1.5"><span>Setiap Hari</span><span class="font-bold text-slate-200">07.00 – 21.00 WIB</span></li>
            <li class="flex justify-between border-b border-slate-800 pb-1.5"><span>Harga Isi Ulang (19L)</span><span class="font-bold text-sky-400"><?= formatRp($settings['harga_galon']) ?> / Galon</span></li>
            <li class="flex justify-between"><span>Status Depot</span><span class="font-bold <?= $isOpen ? 'text-emerald-400' : 'text-rose-400' ?>"><?= $isOpen ? 'Sedang Buka' : 'Tutup Sementara' ?></span></li>
          </ul>
        </div>
        <div class="space-y-2.5">
          <h4 class="text-xs font-extrabold uppercase tracking-wider text-white">Arsitektur Teknologi</h4>
          <p class="text-xs text-slate-400 leading-relaxed">
            Dikembangkan menggunakan <strong>PHP <?= phpversion() ?></strong>, <strong>PostgreSQL (Supabase)</strong>, <strong>Tailwind CSS</strong>, dan di-hosting melalui <strong>GitHub + Vercel</strong>.
          </p>
        </div>
      </div>
      <div class="mt-8 pt-5 border-t border-slate-800 flex flex-col sm:flex-row items-center justify-between gap-2 text-[11px] text-slate-500">
        <span>&copy; 2026 <strong class="text-slate-300">Isi Ulang Air Minum Zalfa (Zalfa Water)</strong></span>
        <span>Sistem Informasi Manajemen &amp; Pemesanan Online (PHP &amp; SQL)</span>
      </div>
    </div>
  </footer>

  <!-- MODAL LOGIN ADMIN -->
  <div id="auth-modal" class="fixed inset-0 z-50 <?= $loginErr ? '' : 'hidden' ?> bg-slate-900/75 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-md w-full p-6 sm:p-8 shadow-2xl border border-slate-200 relative">
      <button type="button" onclick="document.getElementById('auth-modal').classList.add('hidden')" class="absolute top-5 right-5 p-2 text-slate-400 hover:text-slate-700 cursor-pointer">&times;</button>
      <h2 class="text-lg font-extrabold text-slate-900">Dashboard Pengelola</h2>
      <p class="text-xs text-slate-500 mb-5">Otorisasi Kasir &amp; Admin (PHP Cookie Session)</p>

      <form method="POST" class="space-y-4">
        <input type="hidden" name="action" value="login">
        <div>
          <label class="block text-xs font-bold text-slate-700 mb-1.5">Username</label>
          <input type="text" name="username" required placeholder="admin" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-sm outline-none">
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-700 mb-1.5">Password / PIN</label>
          <input type="password" name="password" required placeholder="••••••••" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-sm outline-none">
          <?php if ($loginErr): ?>
            <p class="text-xs text-rose-600 font-semibold mt-1.5">Username atau password salah.</p>
          <?php endif; ?>
        </div>
        <button type="submit" class="w-full py-3 px-4 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-bold text-sm cursor-pointer">Masuk ke Dashboard Admin</button>
      </form>
    </div>
  </div>

  <script>
    const HARGA_GALON = <?= (int)$settings['harga_galon'] ?>;
    function updatePubPreview() {
      const qty = parseInt(document.getElementById('pub-jumlah').value) || 1;
      const jarak = parseFloat(document.getElementById('pub-jarak').value) || 0;
      document.getElementById('pub-total-price').textContent = 'Rp ' + (qty * HARGA_GALON).toLocaleString('id-ID');
      const box = document.getElementById('pub-rule-box');
      const badge = document.getElementById('pub-rule-badge');
      const text = document.getElementById('pub-rule-text');
      if (jarak <= 3) {
        box.className = 'p-4 rounded-2xl bg-sky-50 border border-sky-200 flex items-center justify-between gap-4';
        badge.className = 'inline-block text-[11px] font-extrabold uppercase px-2.5 py-0.5 rounded-md bg-sky-200/80 text-sky-900';
        badge.textContent = `Jarak ${jarak} km (≤ 3 km) • Diantar Kurir`;
        text.textContent = 'Pesanan Anda akan langsung diantar oleh kurir Zalfa Water ke alamat tujuan.';
      } else {
        box.className = 'p-4 rounded-2xl bg-amber-50 border border-amber-200 flex items-center justify-between gap-4';
        badge.className = 'inline-block text-[11px] font-extrabold uppercase px-2.5 py-0.5 rounded-md bg-amber-200/80 text-amber-900';
        badge.textContent = `Jarak ${jarak} km (> 3 km) • Ambil Sendiri`;
        text.textContent = 'Jarak di atas 3 km. Galon akan disiapkan untuk Anda ambil di depot.';
      }
    }
  </script>
</body>
</html>
