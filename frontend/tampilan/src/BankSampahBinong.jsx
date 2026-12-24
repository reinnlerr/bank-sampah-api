import { useState, useEffect } from "react";
import { Home, BookOpen, Tags, User, PlusCircle, Wallet, Recycle, ArrowDownLeft, ArrowUpRight, Users, Scale, Building2, LayoutDashboard, Eye, EyeOff, X, Trash2, Download, LogOut } from "lucide-react";

const APP_NAME = "Bank Sampah Kelurahan Binong";

/* ===== Tema ===== */
const CSS = `@import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;700;800&display=swap');
.app{font-family:'Plus Jakarta Sans',Inter,sans-serif;background:#F8F9F7;color:#1A1F1C}
.num{font-variant-numeric:tabular-nums}.mut{color:#5A645E}.kr{color:#1E6F50}.db{color:#A63A3A}
.card{background:#fff;border:1px solid #E2E6E1;border-radius:12px}
.pri{background:#1B4332;color:#fff}.pri:hover{background:#143225}
.on{background:#E5EFE9;color:#1B4332}.tint{background:#EEF3EF;color:#1B4332}
.bar{background:#1B4332;color:#fff;border-bottom:4px solid #B07D2B}
.book{background-color:#1B4332;background-image:repeating-linear-gradient(transparent 0 27px,rgba(255,255,255,.06) 27px 28px);color:#fff;border-radius:6px 16px 16px 6px;border-left:10px solid #B07D2B}
.inp{width:100%;background:#fff;border:1px solid #cfd5ce;border-radius:8px;padding:10px 12px;min-height:46px}
.app button{cursor:pointer}.app button:disabled{opacity:.45;cursor:not-allowed}
.app :focus-visible{outline:2px solid #B07D2B;outline-offset:2px}
.rule>*+*{border-top:1px solid #E2E6E1}`;

const Brand = () => <div className="flex items-center gap-3"><span className="tint rounded-full p-2"><Recycle size={24} /></span><span className="leading-tight"><b className="block">{APP_NAME}</b><span className="text-xs opacity-75">Layanan tabungan sampah warga</span></span></div>;

/* ===== Data mock (mengikuti kontrak backend) ===== */
const UNITS = [
  { id_unit: 1, nama_unit: "Bank Sampah Utama Kelurahan Binong", tipe_unit: "utama", rw: null, nama_ketua: "Hj. Euis Komariah", status_aktif: true, jumlah_warga: 0 },
  { id_unit: 2, nama_unit: "BSU RW 01", tipe_unit: "unit_rw", rw: "01", nama_ketua: "Dedi Supriadi", status_aktif: true, jumlah_warga: 2 },
  { id_unit: 3, nama_unit: "BSU RW 02", tipe_unit: "unit_rw", rw: "02", nama_ketua: "Yati Nurhayati", status_aktif: true, jumlah_warga: 2 },
];
const KATEGORI = [["Arsip","Kertas",1600],["Duplex","Kertas",1600],["Dus","Kardus",1600],["PE","Plastik",1500],["Emberan","Plastik",1600],["Kerasan","Plastik",400],["Jelantah","Minyak",200],["HD","Plastik",900]]
  .map(([nama_sampah, jenis_kategori, harga_per_kg], i) => ({ id_kategori: i + 1, nama_sampah, jenis_kategori, harga_per_kg, satuan: "kg", is_active: true }));
const mkUser = (id_user, id_unit, nama_lengkap, no_hp, role, rt) => ({ id_user, id_unit, nama_unit: UNITS[id_unit - 1].nama_unit, nama_lengkap, no_hp, role, rt, saldo_aktif: 0, pin: "123456" });
const USERS = [
  mkUser(1,1,"Hj. Euis Komariah","081200000001","utama","03"),
  mkUser(2,2,"Dedi Supriadi","081200000002","bsu","01"),
  mkUser(3,3,"Yati Nurhayati","081200000003","bsu","02"),
  mkUser(11,2,"Siti Aminah","081200000011","warga","02"),
  mkUser(12,3,"Asep Ridwan","081200000012","warga","04"),
  mkUser(13,2,"Rina Marlina","081200000013","warga","03"),
  mkUser(14,3,"Ujang Hermawan","081200000014","warga","01"),
];

// HANYA MOCK: kredensial petugas dan OTP wajib diverifikasi server, jangan ikut ke produksi
const SANDI_DEMO = "Petugas#Binong2026", OTP_DEMO = "000000";

/* ===== Util & logika transaksi (ganti dengan API) ===== */
const sen = n => Math.round(n * 100);
const subtotal = (berat, harga) => Math.round(sen(berat) * sen(harga) / 100) / 100;
const rp = n => "Rp " + n.toLocaleString("id-ID", { minimumFractionDigits: sen(n) % 100 ? 2 : 0, maximumFractionDigits: 2 });
const kg = n => n.toLocaleString("id-ID", { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + " kg";
const tgl = s => new Date(s.slice(0, 10) + "T00:00:00").toLocaleDateString("id-ID", { day: "numeric", month: "short", year: "numeric" });
const today = () => new Date().toLocaleDateString("sv-SE");
const parseKg = s => /^\d+([.,]\d{1,2})?$/.test(s.trim()) ? parseFloat(s.replace(",", ".")) : NaN;
const itemsOf = rows => rows.map(({ id_kategori: id, berat_kg }) => { const k = KATEGORI[id - 1]; return { id_kategori: id, nama_sampah: k.nama_sampah, berat_kg, harga_satuan: k.harga_per_kg, subtotal_rupiah: subtotal(berat_kg, k.harga_per_kg) }; });

// body sama dengan POST /setor {id_warga, items, catatan} dan POST /tarik {id_warga, nominal, keterangan}
function catat(db, tipe, body, petugas, tanggal = new Date().toLocaleString("sv-SE")) {
  const w = db.users.find(u => u.id_user === body.id_warga);
  const items = tipe === "setor" ? itemsOf(body.items) : [];
  const kredit = items.reduce((a, i) => a + sen(i.subtotal_rupiah), 0) / 100;
  const debit = tipe === "tarik" ? body.nominal : 0;
  if (sen(debit) > sen(w.saldo_aktif)) return db;
  const saldo = (sen(w.saldo_aktif) + sen(kredit) - sen(debit)) / 100;
  const id = db.mutasi.filter(m => m.tipe === tipe).length + 1;
  const m = { tipe, arah: tipe === "setor" ? "kredit" : "debit", id_transaksi: id, tanggal,
    keterangan: (tipe === "setor" ? body.catatan : body.keterangan) || (tipe === "setor" ? "Setor " + items.map(i => i.nama_sampah).join(", ") : "Tarik tunai"),
    berat_kg: items.reduce((a, i) => a + i.berat_kg, 0), kredit, debit, saldo_setelah: saldo, id_warga: w.id_user, nama_warga: w.nama_lengkap,
    nama_petugas: petugas.nama_lengkap, id_unit: petugas.id_unit, nama_unit: petugas.nama_unit };
  return { users: db.users.map(u => u.id_user === w.id_user ? { ...u, saldo_aktif: saldo } : u), mutasi: [...db.mutasi, m], detail: tipe === "setor" ? { ...db.detail, [id]: items } : db.detail };
}
// Tiruan GET /setor/{id}
const getSetor = (db, id) => ({ items: db.detail[id] });
// Tiruan GET /rekap?dari=&sampai=&id_unit=
function getRekap(db, { dari, sampai, id_unit }) {
  const out = {};
  db.mutasi.filter(m => m.tipe === "setor" && (!id_unit || m.id_unit === id_unit) && (!dari || m.tanggal >= dari) && (!sampai || m.tanggal.slice(0, 10) <= sampai))
    .forEach(m => getSetor(db, m.id_transaksi).items.forEach(i => { const x = out[i.nama_sampah] ||= { nama_sampah: i.nama_sampah, berat_kg: 0, rupiah: 0 }; x.berat_kg += i.berat_kg; x.rupiah = (sen(x.rupiah) + sen(i.subtotal_rupiah)) / 100; }));
  return Object.values(out);
}
const SEED = [
  [11,"2026-10-06",[[3,6.4],[1,2.25]]], [12,"2026-10-13",[[4,3.1],[5,2]]], [13,"2026-11-03",[[2,4.5],[7,3]]],
  [11,"2026-11-17",[[4,1.9],[8,2.6]]], [14,"2026-11-24",[[3,12],[6,3.75]]], [11,"2026-12-01",10000,"Tarik untuk bayar iuran kebersihan"],
  [12,"2026-12-08",[[1,8.2]]], [13,"2026-12-15",[[5,3.4],[3,5]]], [11,"2026-12-19",[[7,2],[3,4.8]]],
].reduce((db, [id_warga, tanggal, x, keterangan]) => {
  const petugas = USERS[[11,13].includes(id_warga) ? 1 : 2];
  return Array.isArray(x) ? catat(db, "setor", { id_warga, items: x.map(([id_kategori, berat_kg]) => ({ id_kategori, berat_kg })) }, petugas, tanggal) : catat(db, "tarik", { id_warga, nominal: x, keterangan }, petugas, tanggal);
}, { users: USERS, mutasi: [], detail: {} });

/* ===== Komponen dasar ===== */
const Btn = ({ ghost, className = "", ...p }) => <button type="button" className={`rounded-md px-4 py-2.5 font-bold inline-flex items-center justify-center gap-2 ${ghost ? "card" : "pri"} ${className}`} {...p} />;
const Field = ({ label, error, ...p }) => <label className="block text-sm font-medium">{label}<input className="inp mt-1" {...p} />{error && <span role="alert" className="db block mt-1">{error}</span>}</label>;
const Empty = ({ children }) => <p className="mut text-center p-8 text-sm">{children}</p>;
const Stat = ({ label, value, icon: I = Wallet }) => <div className="card p-4 flex flex-col sm:flex-row sm:items-center gap-3"><span className="tint rounded-lg p-2.5 self-start sm:self-auto"><I size={22} /></span><div><div className="mut text-sm">{label}</div><div className="num font-extrabold text-xl">{value}</div></div></div>;
const H = ({ children }) => <h2 className="font-extrabold text-2xl">{children}</h2>;

/* ===== Buku tabungan & riwayat ===== */
function Buku({ rows, showNama, onOpen }) {
  if (!rows.length) return <div className="card"><Empty>Belum ada mutasi. Coba ubah filter, atau catat setoran pertama.</Empty></div>;
  return <div className="card rule overflow-hidden">{rows.map(m => { const I = m.kredit ? ArrowDownLeft : ArrowUpRight; return (
    <button key={m.tipe + m.id_transaksi} onClick={() => m.tipe === "setor" && onOpen(m)} className="w-full text-left p-4 flex items-center gap-3">
      <span className={`tint rounded-full p-2 ${m.kredit ? "kr" : "db"}`}><I size={18} /></span>
      <span className="flex-1 min-w-0"><b className="block">{showNama ? m.nama_warga : m.keterangan}</b><span className="mut block text-sm">{tgl(m.tanggal)}{showNama && ", " + m.keterangan}{m.berat_kg > 0 && ", " + kg(m.berat_kg)}</span></span>
      <span className="num text-right"><b className={`block ${m.kredit ? "kr" : "db"}`}>{m.kredit ? "+ " + rp(m.kredit) : "- " + rp(m.debit)}</b><span className="mut text-xs">Saldo {rp(m.saldo_setelah)}</span></span>
    </button>); })}</div>;
}

function Riwayat({ db, me, rows, staf, onOpen }) {
  const [f, set] = useState({ tipe: "", dari: "", sampai: "", unit: "" });
  const on = k => e => set({ ...f, [k]: e.target.value });
  const list = rows.filter(m => (!f.tipe || m.tipe === f.tipe) && (!f.dari || m.tanggal >= f.dari) && (!f.sampai || m.tanggal.slice(0, 10) <= f.sampai) && (!f.unit || m.id_unit === +f.unit));
  const rekap = staf ? getRekap(db, { dari: f.dari, sampai: f.sampai, id_unit: staf === "utama" ? +f.unit : me.id_unit }) : [];
  const csv = () => {
    const data = [["Jenis sampah","Berat (kg)","Rupiah"], ...rekap.map(x => [x.nama_sampah, x.berat_kg.toFixed(2).replace(".", ","), String(x.rupiah).replace(".", ",")])];
    const a = document.createElement("a");
    a.href = URL.createObjectURL(new Blob(["\ufeff" + data.map(r => r.map(c => `"${String(c).replace(/"/g, '""').replace(/^[=+\-@]/, "'$&")}"`).join(";")).join("\n")], { type: "text/csv" }));
    a.download = "rekap-bank-sampah.csv"; a.click();
  };
  return <div className="space-y-3">
    <H>{staf ? "Riwayat & rekap" : "Riwayat mutasi"}</H>
    <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
      <label className="text-sm">Tipe<select className="inp" value={f.tipe} onChange={on("tipe")}><option value="">Semua</option><option value="setor">Setor</option><option value="tarik">Tarik</option></select></label>
      <Field label="Dari" type="date" value={f.dari} onChange={on("dari")} />
      <Field label="Sampai" type="date" value={f.sampai} onChange={on("sampai")} />
      {staf === "utama" && <label className="text-sm">Unit<select className="inp" value={f.unit} onChange={on("unit")}><option value="">Semua unit</option>{UNITS.map(u => <option key={u.id_unit} value={u.id_unit}>{u.nama_unit}</option>)}</select></label>}
    </div>
    <Buku rows={[...list].reverse()} showNama={staf} onOpen={onOpen} />
    {staf && <>
      <div className="card rule"><b className="block p-3">Rekap per jenis sampah</b>{rekap.map(({ nama_sampah: n, berat_kg: b, rupiah: r }) => <div key={n} className="num flex justify-between gap-2 p-3 text-sm"><span>{n}</span><span>{kg(b)}</span><b>{rp(r)}</b></div>)}{!rekap.length && <Empty>Tidak ada setoran pada filter ini.</Empty>}</div>
      <Btn onClick={csv} disabled={!rekap.length}><Download size={18} />Export CSV</Btn>
    </>}
  </div>;
}

/* ===== Catat setor & tarik ===== */
function Catat({ tipe, warga, onSave }) {
  const blank = { id: "", berat: "" };
  const [q, setQ] = useState(""), [id, setId] = useState(null), [rows, setRows] = useState([blank]), [nom, setNom] = useState(""), [ket, setKet] = useState(""), [tried, setTried] = useState(false);
  const w = warga.find(u => u.id_user === id);
  const valid = rows.filter(r => r.id && parseKg(r.berat) > 0);
  const pilihan = valid.map(r => ({ id_kategori: +r.id, berat_kg: parseKg(r.berat) }));
  const items = itemsOf(pilihan);
  const total = items.reduce((a, i) => a + sen(i.subtotal_rupiah), 0) / 100;
  const nominal = Number(nom.replace(",", ".")) || 0, kurang = w && nominal > w.saldo_aktif;
  const ok = w && (tipe === "setor" ? valid.length === rows.length : nominal > 0 && !kurang);
  const edit = (i, k, v) => setRows(rows.map((r, j) => j === i ? { ...r, [k]: v } : r));
  const save = () => {
    if (!ok) return setTried(true);
    onSave(tipe, tipe === "setor" ? { id_warga: id, items: pilihan, catatan: ket.trim() } : { id_warga: id, nominal, keterangan: ket.trim() });
    setId(null); setQ(""); setRows([blank]); setNom(""); setKet(""); setTried(false);
  };
  const found = warga.filter(u => (u.nama_lengkap + u.no_hp).toLowerCase().includes(q.toLowerCase()));
  return <div className="space-y-3">
    <H>{tipe === "setor" ? "Catat setor sampah" : "Catat tarik saldo"}</H>
    {w ? <div className="card p-3 flex justify-between items-center gap-2"><span><b>{w.nama_lengkap}</b><span className="mut block text-sm">RT {w.rt}, {w.nama_unit}</span></span><Btn ghost onClick={() => setId(null)}>Ganti</Btn></div>
      : <div><Field label="Cari nasabah" value={q} onChange={e => setQ(e.target.value)} placeholder="Nama atau No. HP" error={tried && "Pilih nasabah dulu."} />
        <div className="card rule mt-2 max-h-56 overflow-y-auto">{found.map(u => <button key={u.id_user} className="w-full text-left p-3" onClick={() => setId(u.id_user)}><b>{u.nama_lengkap}</b><span className="mut text-sm block">RT {u.rt}, {u.nama_unit}</span></button>)}{!found.length && <Empty>Nasabah tidak ditemukan.</Empty>}</div></div>}
    {tipe === "setor" ? <>
      {rows.map((r, i) => { const k = KATEGORI[r.id - 1], b = parseKg(r.berat); return <div key={i} className="card p-3 space-y-2">
        <div className="flex gap-2">
          <select aria-label="Jenis sampah" className="inp" value={r.id} onChange={e => edit(i, "id", e.target.value)}><option value="">Pilih sampah</option>{KATEGORI.filter(k => k.is_active).map(k => <option key={k.id_kategori} value={k.id_kategori}>{k.nama_sampah}</option>)}</select>
          <input aria-label="Berat kg" className="inp num" inputMode="decimal" placeholder="kg, mis. 1,90" value={r.berat} onChange={e => edit(i, "berat", e.target.value)} />
          <button aria-label="Hapus baris" disabled={rows.length === 1} onClick={() => setRows(rows.filter((_, j) => j !== i))} className="db px-2"><Trash2 size={18} /></button>
        </div>
        <div className="num flex justify-between text-sm mut"><span>{k ? rp(k.harga_per_kg) + " /kg" : "Harga per kg"}</span><b className="kr">{k && b > 0 ? rp(subtotal(b, k.harga_per_kg)) : "Rp 0"}</b></div>
        {((r.berat && !(b > 0)) || (tried && (!r.id || !r.berat))) && <p className="db text-sm">Pilih sampah dan isi berat di atas 0, maksimal 2 angka di belakang koma.</p>}
      </div>; })}
      <Btn ghost disabled={rows.length >= 50} onClick={() => setRows([...rows, blank])}><PlusCircle size={18} />Tambah item ({rows.length}/50)</Btn>
    </> : <>
      {w && <div className="book p-4"><span className="text-sm">Saldo aktif saat ini</span><div className="num text-3xl font-extrabold">{rp(w.saldo_aktif)}</div></div>}
      <Field label="Nominal tarik (Rp)" inputMode="decimal" value={nom} onChange={e => /^\d*(,\d{0,2})?$/.test(e.target.value) && setNom(e.target.value)} error={kurang ? `Saldo tidak cukup. Saldo saat ini ${rp(w.saldo_aktif)}` : tried && !(nominal > 0) && "Isi nominal tarik."} />
      {nominal > 0 && <p className="num mut text-sm">{rp(nominal)}</p>}
    </>}
    <Field label={tipe === "setor" ? "Catatan (opsional)" : "Keterangan (opsional)"} value={ket} onChange={e => setKet(e.target.value)} />
    <div className="card p-3 sticky bottom-16 md:bottom-2 flex justify-between items-center gap-2">
      <div className="num">{tipe === "setor" ? <><span className="mut text-sm">{kg(items.reduce((a, i) => a + i.berat_kg, 0))}</span><b className="kr block text-xl">+ {rp(total)}</b></> : <b className="db text-xl">- {rp(nominal)}</b>}</div>
      <Btn onClick={save} disabled={kurang}>Simpan {tipe}</Btn>
    </div>
  </div>;
}

/* ===== Halaman lain ===== */
// HANYA MOCK: captcha asli harus dibuat dan diverifikasi server
const kodeAcak = () => String(Math.floor(10000 + Math.random() * 90000));
function Login({ users, onLogin }) {
  const [hp, setHp] = useState(""), [pin, setPin] = useState(""), [show, setShow] = useState(false), [err, setErr] = useState("");
  const [kode, setKode] = useState(kodeAcak), [cap, setCap] = useState("");
  const [calon, setCalon] = useState(null), [otp, setOtp] = useState(""), [gagal, setGagal] = useState(0), [kunci, setKunci] = useState(false);
  const baru = () => { setKode(kodeAcak()); setCap(""); };
  const salah = pesan => {
    baru();
    if (gagal + 1 < 5) { setGagal(gagal + 1); return setErr(pesan); }
    setGagal(0); setKunci(true); setCalon(null); setOtp(""); setErr("Terlalu banyak percobaan. Tunggu 30 detik.");
    setTimeout(() => { setKunci(false); setErr(""); }, 30000);
  };
  const go = () => {
    if (kunci) return;
    if (calon) return otp === OTP_DEMO ? onLogin(calon) : salah("Kode verifikasi salah.");
    if (cap !== kode) return salah("Kode keamanan salah. Ketik kode yang baru.");
    const u = users.find(u => u.no_hp === hp && pin === (u.role === "warga" ? u.pin : (u.sandi || SANDI_DEMO)) && (u.role === "warga" || UNITS[u.id_unit - 1].status_aktif));
    if (!u) return salah("No. HP atau kata sandi salah.");
    setErr(""); u.role === "warga" ? onLogin(u.id_user) : setCalon(u.id_user);
  };
  return <div className="max-w-5xl mx-auto px-4 py-6 md:py-12">
    <div className="card overflow-hidden grid md:grid-cols-5">
      <div className="pri hidden md:flex md:col-span-3 flex-col gap-8 p-10">
        <Brand />
        <div><h1 className="text-4xl font-extrabold leading-tight">Sampah dipilah, tabungan bertambah.</h1><p className="mt-3 opacity-80">Setiap setoran warga tercatat terbuka, dari timbangan sampai saldo.</p></div>
        <div className="card p-4" style={{ color: "#1A1F1C" }}><b>Harga setor per kg</b><div className="grid grid-cols-2 gap-x-6 mt-2 num text-sm">{KATEGORI.map(k => <div key={k.id_kategori} className="flex justify-between py-1"><span>{k.nama_sampah}</span><b>{rp(k.harga_per_kg)}</b></div>)}</div></div>
      </div>
      <div className="md:col-span-2 p-6 md:p-8 flex flex-col justify-center gap-4" onKeyDown={e => e.key === "Enter" && e.target.tagName === "INPUT" && go()}>
        <div className="md:hidden"><Brand /></div>
        <div><H>{calon ? "Verifikasi" : "Masuk"}</H><p className="mut text-sm">{calon ? "Masukkan 6 angka dari aplikasi autentikator." : "Gunakan No. HP dan PIN atau kata sandi Anda."}</p></div>
        {calon ? <Field key="otp" label="Kode verifikasi" inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={otp} onChange={e => setOtp(e.target.value.replace(/\D/g, ""))} /> : <>
          <Field label="No. HP" type="tel" inputMode="numeric" placeholder="08xxxxxxxxxx" value={hp} onChange={e => setHp(e.target.value.replace(/\D/g, ""))} />
          <div className="flex gap-2 items-end"><div className="flex-1"><Field label="PIN / Kata sandi" type={show ? "text" : "password"} maxLength={64} value={pin} onChange={e => setPin(e.target.value)} /></div><Btn ghost aria-label={show ? "Sembunyikan" : "Lihat"} onClick={() => setShow(!show)}>{show ? <EyeOff size={20} /> : <Eye size={20} />}</Btn></div>
          <div className="tint rounded-lg p-3 flex items-center justify-between gap-2"><span className="num select-none text-2xl font-extrabold tracking-widest line-through">{kode}</span><button type="button" className="text-sm underline p-2" onClick={baru}>Ganti kode</button></div>
          <Field label="Ketik kode di atas" inputMode="numeric" maxLength={5} value={cap} onChange={e => setCap(e.target.value.replace(/\D/g, ""))} />
        </>}
        {err && <p role="alert" className="db text-sm">{err}</p>}
        <Btn className="w-full" disabled={kunci} onClick={go}>{calon ? "Verifikasi" : "Masuk"}</Btn>
      </div>
    </div>
  </div>;
}

function Katalog() {
  const [q, setQ] = useState(""), [j, setJ] = useState("");
  const list = KATEGORI.filter(k => k.is_active && (!j || k.jenis_kategori === j) && k.nama_sampah.toLowerCase().includes(q.toLowerCase()));
  return <div className="space-y-3"><H>Katalog harga sampah</H>
    <div className="flex gap-2"><input aria-label="Cari nama sampah" className="inp" placeholder="Cari nama sampah" value={q} onChange={e => setQ(e.target.value)} />
      <select aria-label="Jenis" className="inp" value={j} onChange={e => setJ(e.target.value)}><option value="">Semua jenis</option>{["Kertas","Kardus","Plastik","Minyak"].map(x => <option key={x}>{x}</option>)}</select></div>
    <div className="card rule">{list.map(k => <div key={k.id_kategori} className="p-3 flex justify-between"><span><b>{k.nama_sampah}</b><span className="mut text-sm block">{k.jenis_kategori}</span></span><b className="num">{rp(k.harga_per_kg)} /kg</b></div>)}{!list.length && <Empty>Sampah tidak ditemukan. Coba nama atau jenis lain.</Empty>}</div>
  </div>;
}

function Profil({ me, onPin }) {
  const staf = me.role !== "warga", nama = staf ? "kata sandi" : "PIN";
  const blank = { pin_lama: "", pin_baru: "", konfirmasi: "" };
  const [f, set] = useState(blank), [err, setErr] = useState({});
  const save = () => {
    const e = {};
    if (f.pin_lama !== (staf ? me.sandi || SANDI_DEMO : me.pin)) e.pin_lama = `Isian ${nama} lama salah.`;
    if (!(staf ? f.pin_baru.length >= 12 : /^\d{4,6}$/.test(f.pin_baru))) e.pin_baru = staf ? "Minimal 12 karakter." : "PIN baru harus 4 sampai 6 angka.";
    if (f.konfirmasi !== f.pin_baru) e.konfirmasi = "Konfirmasi belum sama.";
    setErr(e); if (!Object.keys(e).length) { onPin(f.pin_baru); set(blank); }
  };
  return <div className="space-y-3"><H>Profil</H><div className="card p-4"><b>{me.nama_lengkap}</b><p className="mut">{me.no_hp}, RT {me.rt}, {me.nama_unit}</p></div>
    <div className="card p-4 space-y-3">{[["pin_lama", nama + " lama"],["pin_baru", nama + " baru"],["konfirmasi", "Ulangi " + nama + " baru"]].map(([k, l]) => <Field key={k} label={l} type="password" maxLength={staf ? 64 : 6} value={f[k]} error={err[k]} onChange={e => set({ ...f, [k]: e.target.value })} />)}<Btn onClick={save}>Ganti {nama}</Btn></div></div>;
}

function Dashboard({ me, db, go }) {
  const admin = me.role === "utama";
  const warga = db.users.filter(u => u.role === "warga" && (admin || u.id_unit === me.id_unit));
  const all = db.mutasi.filter(m => admin || m.id_unit === me.id_unit);
  const bulan = all.filter(m => m.tanggal.startsWith(today().slice(0, 7)));
  const sum = (a, k) => a.reduce((t, m) => t + m[k], 0);
  return <div className="space-y-4"><H>{admin ? "Transparansi kelurahan" : me.nama_unit}</H>
    <div className="grid grid-cols-2 lg:grid-cols-3 gap-2">
      <Stat icon={Users} label="Jumlah nasabah" value={warga.length} />{admin && <Stat icon={Building2} label="BSU aktif" value={UNITS.filter(u => u.tipe_unit === "unit_rw" && u.status_aktif).length} />}
      <Stat label="Total saldo warga" value={rp(sum(warga, "saldo_aktif"))} /><Stat icon={Scale} label="Total berat sampah" value={kg(sum(all, "berat_kg"))} /><Stat icon={ArrowDownLeft} label="Total setor" value={rp(sum(all, "kredit"))} /><Stat icon={ArrowUpRight} label="Total tarik" value={rp(sum(all, "debit"))} />
    </div>
    <div className="card p-4 num"><b>Bulan ini</b><p>{bulan.length} transaksi, {kg(sum(bulan, "berat_kg"))}</p><p><span className="kr">Setor {rp(sum(bulan, "kredit"))}</span>, <span className="db">tarik {rp(sum(bulan, "debit"))}</span></p></div>
    <div className="flex gap-2"><Btn onClick={() => go("setor")}>+ Catat Setor</Btn><Btn ghost onClick={() => go("tarik")}>+ Catat Tarik</Btn></div>
    {admin && <div className="card overflow-x-auto"><table className="w-full text-sm num"><thead><tr className="text-left mut">{["Unit","Nasabah","Berat","Setor","Tarik"].map(h => <th key={h} className="p-3">{h}</th>)}</tr></thead><tbody>{UNITS.map(u => { const m = all.filter(x => x.id_unit === u.id_unit); return <tr key={u.id_unit} className="border-t"><td className="p-3 font-bold">{u.tipe_unit === "utama" ? "Bank Utama" : u.nama_unit}</td><td className="p-3">{warga.filter(w => w.id_unit === u.id_unit).length}</td><td className="p-3">{kg(sum(m, "berat_kg"))}</td><td className="p-3 kr">{rp(sum(m, "kredit"))}</td><td className="p-3 db">{rp(sum(m, "debit"))}</td></tr>; })}</tbody></table></div>}
  </div>;
}

/* ===== Kelola data ===== */
function Kelola({ db, me, commit }) {
  const admin = me.role === "utama";
  const [tab, setTab] = useState("nasabah"), [q, setQ] = useState(""), [unit, setUnit] = useState(""), [form, setForm] = useState(null), [err, setErr] = useState({});
  const t = admin ? tab : "nasabah", orang = t === "nasabah" || t === "petugas";
  const idKey = orang ? "id_user" : t === "unit" ? "id_unit" : "id_kategori";
  const semua = orang ? db.users.filter(u => t === "nasabah" ? u.role === "warga" && (admin || u.id_unit === me.id_unit) : u.role !== "warga") : t === "unit" ? UNITS : KATEGORI;
  const list = semua.filter(x => (x.nama_lengkap || x.nama_unit && !orang && x.nama_unit || x.nama_sampah || "").concat(x.no_hp || "").toLowerCase().includes(q.toLowerCase()) && (!unit || t !== "nasabah" || x.id_unit === +unit));
  const opsiUnit = UNITS.map(u => [u.id_unit, u.nama_unit]);
  const rahasia = t === "petugas" ? ["sandi", "Kata sandi (min. 12 karakter)"] : ["pin", "PIN (4 sampai 6 angka)"];
  const fields = form?.reset ? [rahasia] : {
    nasabah: [["nama_lengkap","Nama lengkap"],["no_hp","No. HP"],["rt","RT"], ...(admin ? [["id_unit","Unit", opsiUnit]] : []), ...(form?.[idKey] ? [] : [rahasia])],
    petugas: [["nama_lengkap","Nama lengkap"],["no_hp","No. HP"],["id_unit","Unit", opsiUnit], ...(form?.[idKey] ? [] : [rahasia])],
    unit: [["nama_unit","Nama unit"],["rw","RW"],["nama_ketua","Nama ketua"]],
    kategori: [["nama_sampah","Nama sampah"],["jenis_kategori","Jenis", ["Kertas","Kardus","Plastik","Minyak"].map(x => [x, x])],["harga_per_kg","Harga per kg (Rp)"]],
  }[t];
  const buka = f => { setErr({}); setForm(f); };
  const tulis = data => {
    const baru = !data[idKey];
    if (orang) {
      const u = UNITS[data.id_unit - 1];
      const row = { ...data, id_unit: u.id_unit, nama_unit: u.nama_unit, role: t === "nasabah" ? "warga" : u.tipe_unit === "utama" ? "utama" : "bsu" };
      if (baru) Object.assign(row, { id_user: Math.max(...db.users.map(x => x.id_user)) + 1, saldo_aktif: 0 });
      commit(baru ? [...db.users, row] : db.users.map(x => x.id_user === row.id_user ? row : x));
    } else {
      const arr = t === "unit" ? UNITS : KATEGORI;
      if (baru) arr.push({ ...data, [idKey]: arr.length + 1, ...(t === "unit" ? { tipe_unit: "unit_rw", status_aktif: true, jumlah_warga: 0 } : { satuan: "kg", is_active: true }) });
      else Object.assign(arr[data[idKey] - 1], data);
      commit(t === "unit" ? db.users.map(x => ({ ...x, nama_unit: UNITS[x.id_unit - 1].nama_unit })) : db.users);
    }
  };
  const simpan = () => {
    const e = {}, d = { ...form }; delete d.reset;
    fields.forEach(([k]) => {
      const v = String(d[k] ?? "").trim();
      if (!v) e[k] = "Wajib diisi.";
      else if (k === "no_hp" && (!/^08\d{8,13}$/.test(v) || db.users.some(u => u.no_hp === v && u.id_user !== d.id_user))) e[k] = "Format salah atau sudah dipakai.";
      else if (k === "pin" && !/^\d{4,6}$/.test(v)) e[k] = "PIN harus 4 sampai 6 angka.";
      else if (k === "sandi" && v.length < 12) e[k] = "Minimal 12 karakter.";
      else if (k === "harga_per_kg") { d[k] = Number(v.replace(",", ".")); if (!(d[k] > 0)) e[k] = "Isi angka di atas 0."; }
    });
    setErr(e); if (Object.keys(e).length) return;
    tulis(d); setForm(null);
  };
  const kosong = { id_unit: admin ? 2 : me.id_unit, jenis_kategori: "Kertas" };
  return <div className="space-y-3"><H>Kelola data</H>
    {admin && <div className="flex flex-wrap gap-2">{[["nasabah","Nasabah"],["unit","Unit RW"],["petugas","Petugas"],["kategori","Harga sampah"]].map(([k, l]) => <Btn key={k} ghost={t !== k} onClick={() => { setTab(k); setQ(""); }}>{l}</Btn>)}</div>}
    <input aria-label="Cari" className="inp" placeholder="Cari nama atau No. HP" value={q} onChange={e => setQ(e.target.value)} />
    {admin && t === "nasabah" && <select aria-label="Filter unit" className="inp" value={unit} onChange={e => setUnit(e.target.value)}><option value="">Semua unit</option>{opsiUnit.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select>}
    {t === "kategori" && <p className="mut text-sm">Perubahan harga tidak mengubah transaksi lama.</p>}
    <Btn onClick={() => buka(kosong)}><PlusCircle size={18} />Tambah</Btn>
    <div className="card rule">{list.map(x => { const aktif = t === "unit" ? "status_aktif" : "is_active"; return <div key={x[idKey]} className="p-4 flex flex-wrap items-center gap-2">
      <span className="flex-1 min-w-0"><b>{orang ? x.nama_lengkap : x.nama_unit || x.nama_sampah}</b>{!orang && !x[aktif] && <span className="db text-xs font-bold ml-2">Nonaktif</span>}
        <span className="mut block text-sm num">{orang ? `${x.no_hp}, ${x.nama_unit}${t === "nasabah" ? ", saldo " + rp(x.saldo_aktif) : ""}` : t === "unit" ? `Ketua ${x.nama_ketua}, ${db.users.filter(u => u.role === "warga" && u.id_unit === x.id_unit).length} nasabah` : `${x.jenis_kategori}, ${rp(x.harga_per_kg)} /kg`}</span></span>
      <Btn ghost onClick={() => buka(x)}>Edit</Btn>
      {orang ? <Btn ghost onClick={() => buka({ ...x, reset: true, [rahasia[0]]: "" })}>Reset {t === "petugas" ? "sandi" : "PIN"}</Btn>
        : <Btn ghost disabled={x.tipe_unit === "utama"} onClick={() => tulis({ ...x, [aktif]: !x[aktif] })}>{x[aktif] ? "Nonaktifkan" : "Aktifkan"}</Btn>}
    </div>; })}{!list.length && <Empty>Data tidak ditemukan.</Empty>}</div>
    {form && <div className="fixed inset-0 z-20 flex items-end sm:items-center justify-center" style={{ background: "rgba(26,31,28,.5)" }}>
      <div role="dialog" aria-modal="true" className="card w-full sm:max-w-md p-4 space-y-3 max-h-full overflow-y-auto">
        <H>{form.reset ? "Reset untuk " + form.nama_lengkap : form[idKey] ? "Edit data" : "Tambah data"}</H>
        {fields.map(([k, l, opts]) => opts ? <label key={k} className="block text-sm">{l}<select className="inp" value={form[k]} onChange={e => setForm({ ...form, [k]: e.target.value })}>{opts.map(([v, n]) => <option key={v} value={v}>{n}</option>)}</select></label>
          : <Field key={k} label={l} type={k === "pin" || k === "sandi" ? "password" : "text"} value={form[k] ?? ""} error={err[k]} onChange={e => setForm({ ...form, [k]: e.target.value })} />)}
        <div className="flex justify-end gap-2"><Btn ghost onClick={() => setForm(null)}>Batal</Btn><Btn onClick={simpan}>Simpan</Btn></div>
      </div></div>}
  </div>;
}

/* ===== App ===== */
const STAF = [["home","Dasbor",LayoutDashboard],["setor","Setor",PlusCircle],["tarik","Tarik",Wallet],["riwayat","Riwayat",BookOpen],["katalog","Harga",Tags],["kelola","Kelola",Users]];
const NAV = { warga: [["home","Beranda",Home],["riwayat","Riwayat",BookOpen],["katalog","Harga",Tags],["profil","Profil",User]], bsu: STAF, utama: STAF };

export default function App() {
  const [db, setDb] = useState(SEED), [uid, setUid] = useState(null), [page, setPage] = useState("home"), [detail, setDetail] = useState(null), [toast, setToast] = useState("");
  const me = db.users.find(u => u.id_user === uid);
  const hal = me && (page === "profil" || NAV[me.role].some(n => n[0] === page)) ? page : "home";
  useEffect(() => {
    if (!me || me.role === "warga") return;
    let t;
    const ulang = () => { clearTimeout(t); t = setTimeout(() => { setUid(null); setDetail(null); }, 5 * 60000); };
    const ev = ["pointerdown", "keydown", "scroll"];
    ulang(); ev.forEach(e => window.addEventListener(e, ulang));
    return () => { clearTimeout(t); ev.forEach(e => window.removeEventListener(e, ulang)); };
  }, [uid]);
  const login = id => { setUid(id); setPage("home"); setDetail(null); };
  const notify = t => { setToast(t); setTimeout(() => setToast(""), 3000); };
  const open = m => setDetail({ ...m, ...getSetor(db, m.id_transaksi) });
  const save = (tipe, body) => { const target = db.users.find(u => u.id_user === body.id_warga); if (me.role === "warga" || target?.role !== "warga" || (me.role === "bsu" && target.id_unit !== me.id_unit)) return notify("Anda tidak punya akses untuk transaksi ini"); setDb(d => catat(d, tipe, body, me)); notify(`${tipe === "setor" ? "Setoran" : "Penarikan"} berhasil dicatat`); };
  const mine = me ? db.mutasi.filter(m => me.role === "utama" || (me.role === "bsu" ? m.id_unit === me.id_unit : m.id_warga === uid)) : [];
  let body = null;
  if (me) {
    const warga = db.users.filter(u => u.role === "warga" && (me.role === "utama" || u.id_unit === me.id_unit));
    if (hal === "setor" || hal === "tarik") body = <Catat key={hal + uid} tipe={hal} warga={warga} onSave={save} />;
    else if (hal === "riwayat") body = <Riwayat key={uid} db={db} me={me} rows={mine} staf={me.role !== "warga" && me.role} onOpen={open} />;
    else if (hal === "kelola") body = <Kelola key={uid} db={db} me={me} commit={users => { setDb(d => ({ ...d, users })); notify("Data berhasil disimpan"); }} />;
    else if (hal === "katalog") body = <Katalog />;
    else if (hal === "profil") body = <Profil key={uid} me={me} onPin={pin => { setDb({ ...db, users: db.users.map(u => u.id_user === uid ? { ...u, [u.role === "warga" ? "pin" : "sandi"]: pin } : u) }); notify("Berhasil diganti"); }} />;
    else if (me.role !== "warga") body = <Dashboard me={me} db={db} go={setPage} />;
    else body = <div className="space-y-4"><div><H>Halo, {me.nama_lengkap}</H><p className="mut">Nasabah {me.nama_unit}, RT {me.rt}</p></div>
      <div className="book p-6 md:p-8"><span className="opacity-80">Total saldo aktif</span><div className="num text-4xl md:text-5xl font-extrabold my-2">{rp(me.saldo_aktif)}</div><span className="num text-sm opacity-80">No. nasabah {String(me.id_user).padStart(4, "0")}</span></div>
      <div className="grid grid-cols-2 gap-2"><Btn ghost onClick={() => setPage("riwayat")}>Lihat riwayat</Btn><Btn ghost onClick={() => setPage("katalog")}>Katalog harga</Btn></div>
      <H>Mutasi terakhir</H><Buku rows={mine.slice(-5).reverse()} onOpen={open} /></div>;
  }
  return <div className="app min-h-screen flex flex-col"><style>{CSS}</style>
    {me && <header className="bar"><div className="max-w-6xl mx-auto px-4 py-3 flex items-center justify-between gap-3"><Brand />
      <div className="flex items-center gap-3"><button onClick={() => setPage("profil")} className="flex items-center gap-2 text-right text-sm p-2"><User size={18} /><span className="hidden md:block"><b className="block">{me.nama_lengkap}</b><span className="opacity-75">{me.nama_unit}</span></span></button><button onClick={() => login(null)} className="flex items-center gap-2 text-sm font-bold p-2"><LogOut size={18} />Keluar</button></div></div></header>}
    <div className="flex-1">{!me ? <Login users={db.users} onLogin={login} /> : <div className="max-w-6xl mx-auto md:flex md:gap-2">
      <nav className="card fixed bottom-0 inset-x-0 z-10 flex gap-1 p-1 md:static md:flex-col md:w-52 md:m-4 md:mr-0 md:self-start md:p-2">
        {NAV[me.role].map(([k, l, I]) => <button key={k} onClick={() => setPage(k)} className={`flex-1 flex flex-col md:flex-row items-center gap-1 md:gap-3 p-2 md:p-3 rounded-lg text-xs md:text-sm font-bold ${hal === k ? "on" : "mut"}`}><I size={20} />{l}</button>)}
      </nav>
      <main className="flex-1 min-w-0 p-4 md:p-6 pb-24 md:pb-10">{body}</main>
    </div>}</div>
    {detail && <div className="fixed inset-0 z-20 flex items-end sm:items-center justify-center" style={{ background: "rgba(26,31,28,.5)" }} onClick={() => setDetail(null)}>
      <div role="dialog" aria-modal="true" className="card w-full sm:max-w-md p-4 max-h-full overflow-y-auto" onClick={e => e.stopPropagation()}>
        <div className="flex justify-between"><H>Rincian setoran</H><button aria-label="Tutup" onClick={() => setDetail(null)}><X /></button></div>
        <p className="mut text-sm">{tgl(detail.tanggal)}, petugas {detail.nama_petugas}</p>
        <div className="rule num">{detail.items.map((i, n) => <div key={n} className="py-2 flex justify-between"><span>{i.nama_sampah}<span className="mut block text-sm">{kg(i.berat_kg)} × {rp(i.harga_satuan)}</span></span><b>{rp(i.subtotal_rupiah)}</b></div>)}</div>
        <p className="num kr font-extrabold text-right mt-2">+ {rp(detail.kredit)}</p>
      </div></div>}
    {toast && <div role="status" className="pri fixed top-3 right-3 z-30 rounded-md px-4 py-3 text-sm font-bold">{toast}</div>}
  </div>;
}
