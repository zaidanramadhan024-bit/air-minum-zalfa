const SUPABASE_URL = 'https://rlyrpnziciobbvivnqcd.supabase.co';
const SUPABASE_KEY = 'sb_publishable_wDIDiZTshSVky8QszxuHeg_H3Dkj6U9';
const db = supabase.createClient(SUPABASE_URL, SUPABASE_KEY);

const AUTH_USER = 'admin';
const AUTH_PASS = 'zalfa123';

let state = {
  orders: [],
  customers: [],
  settings: { stok_galon: 25, harga_galon: 5000, not_ready_count: 0, is_open: true }
};

const formatRp = (num) => 'Rp ' + Number(num || 0).toLocaleString('id-ID');
const formatDateTime = (iso) => {
  if (!iso) return '-';
  const d = new Date(iso);
  return d.toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
};

function navigateToSection(sectionId) {
  showPortalView();
  if (window.location.hash) {
    history.replaceState(null, '', window.location.pathname + window.location.search);
  }
  if (sectionId === 'beranda') {
    window.scrollTo({ top: 0, behavior: 'smooth' });
    return;
  }
  const target = document.getElementById(sectionId);
  if (!target) return;
  const navOffset = 76;
  const targetPos = target.getBoundingClientRect().top + window.scrollY - navOffset;
  const maxScroll = document.documentElement.scrollHeight - window.innerHeight;
  window.scrollTo({
    top: Math.min(Math.max(0, targetPos), Math.max(0, maxScroll)),
    behavior: 'smooth'
  });
}

function showToast(msg, type = 'success') {
  const container = document.getElementById('toast-container');
  const el = document.createElement('div');
  const bg = type === 'error' ? 'bg-rose-600' : type === 'warning' ? 'bg-amber-600' : 'bg-slate-900';
  el.className = `${bg} text-white text-xs font-semibold px-4 py-3 rounded-xl shadow-lg pointer-events-auto transition-all`;
  el.textContent = msg;
  container.appendChild(el);
  setTimeout(() => { el.remove(); }, 3500);
}

function openAdminGate() {
  if (sessionStorage.getItem('zalfa_logged_in') === '1') {
    showAdminView();
  } else {
    document.getElementById('auth-modal').classList.remove('hidden');
  }
}

function closeAdminGate() {
  document.getElementById('auth-modal').classList.add('hidden');
}

function showAdminView() {
  document.getElementById('portal-view').classList.add('hidden');
  document.getElementById('portal-nav-links').classList.add('hidden');
  document.getElementById('btn-open-admin').classList.add('hidden');
  document.getElementById('btn-back-portal').classList.remove('hidden');
  document.getElementById('admin-view').classList.remove('hidden');
  window.scrollTo({ top: 0 });
}

function showPortalView() {
  document.getElementById('admin-view').classList.add('hidden');
  document.getElementById('btn-back-portal').classList.add('hidden');
  document.getElementById('portal-view').classList.remove('hidden');
  document.getElementById('portal-nav-links').classList.remove('hidden');
  document.getElementById('btn-open-admin').classList.remove('hidden');
  if (sessionStorage.getItem('zalfa_logged_in') === '1') {
    document.getElementById('btn-admin-label').textContent = 'Buka Dashboard Admin';
  }
}

function lockSystem() {
  sessionStorage.removeItem('zalfa_logged_in');
  document.getElementById('login-user').value = '';
  document.getElementById('login-pin').value = '';
  document.getElementById('btn-admin-label').textContent = 'Login Kasir / Admin';
  showPortalView();
  showToast('Sesi admin dikunci.');
}

function switchTab(tabId) {
  document.querySelectorAll('.tab-content').forEach(el => el.classList.add('hidden'));
  document.getElementById(tabId).classList.remove('hidden');

  document.querySelectorAll('.nav-tab').forEach(btn => {
    btn.classList.remove('bg-sky-600', 'text-white');
    btn.classList.add('text-slate-600', 'hover:bg-slate-100');
  });
  const activeBtn = document.getElementById('btn-' + tabId);
  activeBtn.classList.add('bg-sky-600', 'text-white');
  activeBtn.classList.remove('text-slate-600', 'hover:bg-slate-100');
}

async function loadAllDataFromSupabase() {
  try {
    const [ordersRes, custRes, setRes] = await Promise.all([
      db.from('zalfa_orders').select('*').order('id', { ascending: false }),
      db.from('zalfa_customers').select('*').order('nama', { ascending: true }),
      db.from('zalfa_settings').select('*').eq('id', 1).single()
    ]);

    if (ordersRes.error) throw ordersRes.error;
    state.orders = ordersRes.data || [];
    state.customers = custRes.data || [];
    if (setRes.data) {
      state.settings = {
        ...setRes.data,
        is_open: setRes.data.is_open !== undefined && setRes.data.is_open !== null
          ? setRes.data.is_open
          : (localStorage.getItem('zalfa_is_open') !== 'false')
      };
    }

    refreshUI();
  } catch (err) {
    console.error(err);
    showToast('Gagal memuat data Supabase: ' + err.message, 'error');
  }
}

async function toggleStoreStatus() {
  const nextStatus = !state.settings.is_open;
  state.settings.is_open = nextStatus;
  localStorage.setItem('zalfa_is_open', String(nextStatus));

  const { error } = await db.from('zalfa_settings').update({ is_open: nextStatus }).eq('id', 1);
  if (error) {
    console.warn('Info kolom is_open:', error.message);
  }

  refreshUI();
  showToast(
    nextStatus ? 'Depot sekarang BUKA — pemesanan online aktif!' : 'Depot sekarang TUTUP — pemesanan online dinonaktifkan.',
    nextStatus ? 'success' : 'warning'
  );
}

function applyStoreStatusUI() {
  const isOpen = state.settings.is_open !== false;

  const navPill = document.getElementById('nav-store-status-pill');
  const navDot = document.getElementById('nav-store-dot');
  const navText = document.getElementById('nav-store-text');
  if (isOpen) {
    navPill.className = 'hidden sm:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-bold';
    navDot.className = 'w-2 h-2 rounded-full bg-emerald-500 animate-pulse';
    navText.textContent = 'Buka';
  } else {
    navPill.className = 'hidden sm:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-rose-50 border border-rose-200 text-rose-700 text-xs font-bold';
    navDot.className = 'w-2 h-2 rounded-full bg-rose-500';
    navText.textContent = 'Tutup';
  }

  const heroBadge = document.getElementById('hero-status-badge');
  const heroDot = document.getElementById('hero-status-dot');
  const heroText = document.getElementById('hero-status-text');
  if (isOpen) {
    heroBadge.className = 'text-xs font-bold text-emerald-600 flex items-center gap-1.5';
    heroDot.className = 'w-2 h-2 rounded-full bg-emerald-500';
    heroText.textContent = 'Buka Hari Ini';
  } else {
    heroBadge.className = 'text-xs font-bold text-rose-60
