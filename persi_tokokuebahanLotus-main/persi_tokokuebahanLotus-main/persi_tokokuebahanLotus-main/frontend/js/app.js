let activePage = "dashboard";
let role = "owner";
const esc = s => String(s ?? "").replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
const clock = () => new Date().toLocaleTimeString("id-ID",{hour:"2-digit",minute:"2-digit"}).replace(".",":");
const MONTHS = ["Jan","Feb","Mar","Apr","Mei","Jun","Jul","Agu","Sep","Okt","Nov","Des"];
const fmtDate = iso => { const [y,m,d]=iso.split("-"); return `${d} ${MONTHS[Number(m)-1]} ${y}`; };
function toISODate(value) {
  if(/^\d{4}-\d{2}-\d{2}$/.test(value||""))return value;
  const match=String(value||"").match(/^(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})$/);
  if(!match)return "";
  const month=MONTHS.findIndex(item=>item.toLowerCase()===match[2].slice(0,3).toLowerCase())+1;
  return month?`${match[3]}-${String(month).padStart(2,"0")}-${String(match[1]).padStart(2,"0")}`:"";
}
const todayISO = () => {
  const date=new Date();
  return `${date.getFullYear()}-${String(date.getMonth()+1).padStart(2,"0")}-${String(date.getDate()).padStart(2,"0")}`;
};
function dateOffset(iso,days) {
  const date=new Date(iso+"T00:00:00");
  date.setDate(date.getDate()+days);
  return `${date.getFullYear()}-${String(date.getMonth()+1).padStart(2,"0")}-${String(date.getDate()).padStart(2,"0")}`;
}
const staff = () => authenticatedUser ? authenticatedUser.name : (role==="owner" ? "Amelia Lestari" : "Dinda Putri");
const staffId = () => authenticatedUser ? authenticatedUser.id : (role==="owner" ? "USR-001" : "USR-002");
function logStock(name, type, kind, delta, balance, reference="") {
  const product=products.find(item=>item.name===name);
  const entry={ time:fmtDate(todayISO())+" · "+clock(), productId:product&&product.id, name, type, kind, change:(delta>=0?"+":"")+delta+" unit", balance, by:staff(), byId:staffId(), reference };
  stockLog.unshift(entry);
  return entry;
}
let expenseFilter = { status:"all", category:"all", from:todayISO().slice(0,7)+"-01", to:todayISO() };
let returnFilter = "all";
let reportFilter = { from:todayISO().slice(0,7)+"-01", to:todayISO() };
const rupiah = value => "Rp " + Number(value || 0).toLocaleString("id-ID");
const titles = { dashboard:"Ringkasan", sales:"Transaksi Penjualan", products:"Data Produk", inventory:"Persediaan & Stok", returns:"Retur & Kedaluwarsa", expenses:"Pengeluaran Operasional", reports:"Laporan Toko" };
const content = document.getElementById("content");
function productBatches(name) {
  const product=products.find(item=>item.name===name);
  return batches.filter(batch=>product&&batch.productId?batch.productId===product.id:batch.product===name);
}
function productStock(name) { return productBatches(name).reduce((sum,batch)=>sum+Number(batch.stock||0),0); }
function syncProductStock(name) {
  const product=products.find(item=>item.name===name);
  if(product)product.stock=productStock(name);
  return product;
}
function productExpiry(name) {
  const dated=productBatches(name).filter(batch=>batch.stock>0&&batch.expiry).sort((a,b)=>a.expiry.localeCompare(b.expiry));
  return dated.length?fmtDate(dated[0].expiry):"—";
}
function availableBatches(name) {
  return productBatches(name).filter(batch=>batch.stock>0).sort((a,b)=>a.expiry.localeCompare(b.expiry));
}
function expiringBatches(days=30) {
  const today=todayISO(), earliest=dateOffset(today,-30), latest=dateOffset(today,days);
  return batches.filter(batch=>batch.stock>0&&batch.expiry>=earliest&&batch.expiry<=latest).sort((a,b)=>a.expiry.localeCompare(b.expiry));
}
function takeFromBatches(name, quantity) {
  let remaining=quantity;
  const changes=[];
  for(const batch of availableBatches(name)){
    const taken=Math.min(batch.stock,remaining);
    batch.stock-=taken;
    if(taken)changes.push({batchId:batch.id,quantity:taken});
    remaining-=taken;
    if(!remaining)break;
  }
  if(remaining)throw new Error(`Stok batch ${name} tidak mencukupi.`);
  syncProductStock(name);
  return changes;
}
function batchSelect(name, id="batch-select") {
  const options=availableBatches(name).map(batch=>`<option value="${esc(batch.id)}">${esc(batch.id)} · kedaluwarsa ${fmtDate(batch.expiry)} · ${batch.stock} unit</option>`).join("");
  return `<select id="${id}" required>${options||'<option value="">Tidak ada stok batch</option>'}</select>`;
}

function badge(text, kind="") { return `<span class="badge ${kind}">${text}</span>`; }
function heading(title, subtitle, actions="") {
  return `<div class="page-heading"><div><div class="eyebrow">Toko Bahan Kue Lotus Palembang</div><h1>${title}</h1><p class="subheading">${subtitle}</p></div><div class="heading-actions">${actions}</div></div>`;
}
function button(text, action, style="primary", extra="") {
  return `<button class="btn btn-${style}" data-action="${action}" ${extra}>${text}</button>`;
}
function stat(label, value, note, icon) {
  return `<div class="card stat-card"><div class="stat-top"><span>${label}</span><span class="stat-icon">${icon}</span></div><div class="stat-value">${value}</div><div class="stat-note">${note}</div></div>`;
}
function tableRows(rows) {
  return rows.map(p => `<tr><td><div class="product-name"><span class="product-thumb">${p.icon}</span><span>${esc(p.name)}<small class="product-meta">${esc(p.category)} · ${esc(p.unit||"unit")}</small></span></div></td><td>${rupiah(p.buy)}</td><td><b>${rupiah(p.price)}</b></td><td>${p.stock} ${esc(p.unit||"unit")}</td><td>${p.min} ${esc(p.unit||"unit")}</td><td>${productExpiry(p.name)}</td><td>${badge(p.status,p.status==="Aktif"?"":"neutral")}</td><td>${p.stock<=p.min?badge(p.stock===0?"Habis":"Stok menipis",p.stock===0?"danger":"warn"):badge("Tersedia")}</td><td><button class="text-link" data-action="edit-product" data-name="${esc(p.name)}">Kelola ···</button></td></tr>`).join("");
}
function productTable(rows=products) {
  return `<div class="card table-card"><div class="table-wrap"><table><thead><tr><th>Nama produk</th><th>Harga beli</th><th>Harga jual</th><th>Stok saat ini</th><th>Min. stok</th><th>Kedaluwarsa terdekat</th><th>Status aktif</th><th>Kondisi stok</th><th></th></tr></thead><tbody>${tableRows(rows)}</tbody></table></div><div class="table-footer"><span>Menampilkan ${rows.length} dari ${products.length} produk</span><span>Status aktif terpisah dari kondisi stok</span></div></div>`;
}
function stockTable(rows=products) {
  return `<div class="card table-card"><div class="table-wrap"><table><thead><tr><th>Nama produk</th><th>Stok saat ini</th><th>Min. stok</th><th>Kedaluwarsa terdekat</th><th>Kondisi stok</th></tr></thead><tbody>${rows.map(p=>`<tr><td><div class="product-name"><span class="product-thumb">${p.icon}</span><span>${esc(p.name)}<small class="product-meta">${esc(p.category)} · ${esc(p.unit||"unit")}</small></span></div></td><td><b>${p.stock} ${esc(p.unit||"unit")}</b></td><td>${p.min} ${esc(p.unit||"unit")}</td><td>${productExpiry(p.name)}</td><td>${p.stock<=p.min?badge(p.stock===0?"Stok habis":"Stok menipis",p.stock===0?"danger":"warn"):badge("Tersedia")}</td></tr>`).join("")}</tbody></table></div><div class="table-footer"><span>Menampilkan ${rows.length} produk</span><span>Stok diperbarui otomatis saat transaksi</span></div></div>`;
}
function dashboard() {
  if(salesDate!==todayISO()){salesDate=todayISO();salesToday=0;txToday=0;}
  const owner = role === "owner";
  const dateLabel=fmtDate(todayISO());
  const activeProducts=products.filter(p=>p.status==="Aktif").length;
  const low = products.filter(p=>p.stock<=p.min);
  const pending = expenses.filter(e=>e.status==="Menunggu").length;
  const expiring=expiringBatches();
  const dayLabels=Array.from({length:7},(_,i)=>dateOffset(todayISO(),i-6));
  const weekBars=dayLabels.map((date,i)=>{
    const previous=dateOffset(date,-7);
    const totalFor=day=>salesLog.filter(s=>toISODate(s.date)===day).reduce((sum,s)=>sum+Number(s.total||0),0);
    return {date,label:new Date(date+"T00:00:00").toLocaleDateString("id-ID",{weekday:"short"}),current:totalFor(date),previous:totalFor(previous),today:date===todayISO()};
  });
  const weekTotal=weekBars.reduce((sum,item)=>sum+item.current,0);
  const previousTotal=weekBars.reduce((sum,item)=>sum+item.previous,0);
  const chartMax=Math.max(weekTotal,previousTotal,1);
  const trend=previousTotal?`${weekTotal>=previousTotal?"↑":"↓"} ${Math.round(Math.abs(weekTotal-previousTotal)/previousTotal*100)}% dibanding 7 hari sebelumnya`:"Belum ada data pada 7 hari sebelumnya";
  return `${heading(`Selamat datang, ${esc((authenticatedUser&&authenticatedUser.name.split(" ")[0])||"Amelia")} 👋`, `Ringkasan operasional Toko Lotus · ${dateLabel}. Angka penjualan dan transaksi menunjukkan periode hari ini.`, owner ? button("＋ Tambah Produk", "add-product") : button("＋ Transaksi Baru", "new-sale"))}
    <div class="grid stats">
      ${stat("Penjualan hari ini · "+dateLabel, rupiah(salesToday), "Akumulasi penjualan pada hari ini", "↗")}
      ${stat("Transaksi hari ini · "+dateLabel, txToday, "Rata-rata " + rupiah(txToday?Math.round(salesToday/txToday):0) + " / transaksi hari ini", "▣")}
      ${stat("Produk aktif", activeProducts, `dari ${products.length} produk terdaftar · stok dipantau saat ini`, "◈")}
      ${stat(owner ? "Perlu perhatian · saat ini" : "Stok menipis · saat ini", owner ? (low.length+expiring.length+pending)+" item" : low.length+" item", owner ? `${low.length} stok kritis · ${expiring.length} batch mendekati kedaluwarsa · ${pending} pengeluaran menunggu` : "Kondisi stok dihitung dari stok sekarang vs minimum", "⚑")}
    </div>
    <div class="grid dashboard-grid">
      <section class="card panel"><div class="panel-head"><div><h2 class="panel-title">Ringkasan penjualan</h2><p class="panel-subtitle">Total penjualan 7 hari terakhir dibandingkan 7 hari sebelumnya · per hari</p></div></div>
        <div class="sales-summary"><strong>${rupiah(weekTotal)}</strong><span>${esc(trend)}</span></div>
        <div class="chart">${weekBars.map(d=>`<div class="chart-col"><div class="chart-bars"><i class="bar" title="${fmtDate(dateOffset(d.date,-7))}: ${rupiah(d.previous)}" style="height:${Math.max(d.previous?3:0,d.previous/chartMax*100)}%"></i><i class="bar ${d.today?"current":""}" title="${fmtDate(d.date)}: ${rupiah(d.current)}" style="height:${Math.max(d.current?3:0,d.current/chartMax*100)}%"></i></div><small>${d.label}</small></div>`).join("")}</div>
        <div class="legend"><span><i></i>7 hari sebelumnya</span><span><i class="current"></i>7 hari terakhir</span></div>
      </section>
      <section class="card panel"><div class="panel-head"><div><h2 class="panel-title">Perlu perhatian</h2><p class="panel-subtitle">Hal yang perlu segera ditindaklanjuti</p></div><button class="text-link" data-page="inventory">Lihat semua</button></div>
        <div class="alert-list">
          ${low.slice(0,1).map(p=>`<div class="alert-row"><span class="alert-mark red">!</span><div class="alert-copy"><strong>${esc(p.name)}</strong><small>Stok tersisa ${p.stock} · Minimum ${p.min}</small></div><span class="alert-tag red">Stok rendah</span></div>`).join("")}
          ${expiring.slice(0,1).map(batch=>`<div class="alert-row"><span class="alert-mark">◷</span><div class="alert-copy"><strong>${esc(batch.product)} · Batch ${esc(batch.id)}</strong><small>Kedaluwarsa ${fmtDate(batch.expiry)} · ${batch.stock} unit</small></div><span class="alert-tag">Kedaluwarsa</span></div>`).join("")}
          ${owner&&pending?`<div class="alert-row"><span class="alert-mark">◉</span><div class="alert-copy"><strong>${pending} pengeluaran menunggu</strong><small>Perlu verifikasi pemilik toko</small></div><span class="alert-tag">Menunggu</span></div>`:""}
        </div>
      </section>
    </div>
    <div class="grid bottom-grid">
      <section class="card panel"><div class="panel-head"><div><h2 class="panel-title">Produk dengan stok rendah</h2><p class="panel-subtitle">Pantau ketersediaan barang di toko</p></div><button class="text-link" data-page="inventory">Kelola stok →</button></div>
        <div class="table-wrap"><table><thead><tr><th>Produk</th><th>Stok</th><th>Minimum</th><th>Status</th></tr></thead><tbody>
          ${low.map(p=>`<tr><td><div class="product-name"><span class="product-thumb">${p.icon}</span>${esc(p.name)}</div></td><td>${p.stock} unit</td><td>${p.min} unit</td><td>${p.stock===0?badge("Stok habis","danger"):badge("Stok menipis","warn")}</td></tr>`).join("")||'<tr><td colspan="4" class="empty-note">Semua stok dalam kondisi aman.</td></tr>'}
        </tbody></table></div>
      </section>
      <section class="card panel"><div class="panel-head"><div><h2 class="panel-title">Aktivitas terbaru</h2><p class="panel-subtitle">Aktivitas operasional hari ini</p></div></div>
        <div class="activity-list">
          ${recentActs.slice(0,2).join("")}
          <div class="activity"><i class="activity-dot"></i><div class="activity-copy"><b>Penjualan #TRX-0284</b> berhasil dibayar Rp 185.000<small>09:42 · Kasir Dinda</small></div></div>
          <div class="activity"><i class="activity-dot" style="background:var(--orange);box-shadow:0 0 0 4px var(--orange-soft)"></i><div class="activity-copy"><b>Pengeluaran</b> pembelian kantong plastik diajukan<small>09:18 · Kasir Dinda</small></div></div>
          <div class="activity"><i class="activity-dot" style="background:var(--blue);box-shadow:0 0 0 4px var(--blue-soft)"></i><div class="activity-copy"><b>Stok diperbarui</b> Tepung Terigu +24 unit<small>08:55 · Amelia Lestari</small></div></div>
        </div>
      </section>
    </div>`;
}
function productsPage() {
  const owner = role === "owner";
  const actions = owner ? `${button("Ubah Harga", "price-product", "light")} ${button("＋ Tambah Produk", "add-product")}` : "";
  return `${heading("Data Produk", "Kelola katalog, harga, stok minimum, dan status produk.", actions)}
    <div class="toolbar"><div class="search"><span>⌕</span><input id="product-search" placeholder="Cari nama produk atau kategori..."></div><select class="filter-select" id="product-filter"><option value="all">Semua status</option><option value="low">Stok menipis</option><option value="Aktif">Aktif</option><option value="Nonaktif">Nonaktif</option></select><div class="toolbar-spacer"></div><span style="color:var(--muted);font-size:10px">${products.length} produk terdaftar</span></div>
    <div id="product-table">${productTable()}</div>`;
}
function salesPage() {
  return `${heading("Transaksi Penjualan", "Pilih produk, atur jumlah, lalu selesaikan pembayaran dan cetak struk.", button("Lihat Arsip Transaksi", "archive-sales", "light"))}
    <div class="grid section-grid">
      <section class="card panel"><div class="panel-head"><div><h2 class="panel-title">Pilih produk belanja</h2><p class="panel-subtitle">Cari produk atau pilih dari daftar yang tersedia</p></div><span class="badge">Stok tersedia</span></div>
        <div class="toolbar"><div class="search"><span>⌕</span><input id="sale-search" placeholder="Ketik nama produk..."></div></div>
        <div class="table-wrap"><table><thead><tr><th>Produk</th><th>Harga jual</th><th>Stok</th><th></th></tr></thead><tbody id="sale-products">${saleRows("")}</tbody></table></div>
      </section>
      <section class="card panel"><div class="panel-head"><div><h2 class="panel-title">Ringkasan tagihan</h2><p class="panel-subtitle">Transaksi baru · #TRX-${String(nextTrx).padStart(4,"0")}</p></div><span class="badge info" id="cart-count">0 item</span></div>
        <div id="cart-lines" class="empty-note">Belum ada produk dipilih.<br><small>Pilih produk di sebelah kiri untuk memulai.</small></div>
        <div class="receipt-rule"></div><div class="receipt-total"><span>Subtotal</span><b id="cart-subtotal">Rp 0</b></div><div class="receipt-total"><span>Diskon</span><span>Rp 0</span></div><div class="receipt-total grand"><span>Total tagihan</span><span id="cart-total">Rp 0</span></div>
        <div style="margin-top:16px" id="pay-button">${button("Lanjut ke Pembayaran →", "checkout", "primary", "disabled")}</div>
      </section>
    </div>`;
}
function inventoryPage() {
  const owner = role === "owner";
  return `${heading("Persediaan & Stok", "Pantau saldo stok terkini dan catat setiap pergerakan barang.", owner ? `${button("Koreksi Stok", "adjust-stock", "light")} ${button("＋ Repack Produk", "repack")} ${button("Riwayat Repack", "repack-history", "light")}` : "")}
    <div class="mini-metrics">${[['Total SKU',products.length],['Stok menipis',products.filter(p=>p.stock>0&&p.stock<=p.min).length+' item'],['Stok habis',products.filter(p=>p.stock===0).length+' item']].map(x=>`<div class="mini-metric"><small>${x[0]} · saat ini</small><strong>${x[1]}</strong></div>`).join("")}</div>
    <div class="toolbar"><div class="search"><span>⌕</span><input id="stock-search" placeholder="Cari produk..."></div><select class="filter-select" id="stock-category"><option value="">Semua kategori</option><option value="Bahan kue">Bahan kue</option><option value="Dairy">Dairy</option></select><div class="toolbar-spacer"></div><button class="btn btn-light" data-action="stock-history">◷ Riwayat Stok</button></div>
    <div class="grid section-grid"><div id="stock-table">${role==="owner"?productTable():stockTable()}</div>
      <aside class="card panel"><div class="panel-head"><div><h2 class="panel-title">Ketersediaan cepat</h2><p class="panel-subtitle">Stok yang butuh perhatian</p></div></div>
      <div class="alert-list">${products.filter(p=>p.stock<=p.min).map(p=>`<div class="alert-row"><span class="alert-mark ${p.stock===0?'red':''}">!</span><div class="alert-copy"><strong>${esc(p.name)}</strong><small>Sisa ${p.stock} · Minimum ${p.min}</small></div>${badge(p.stock===0?"Habis":"Rendah",p.stock===0?"danger":"warn")}</div>`).join("")}</div>
      <div class="notice warn" style="margin-top:16px">Penjualan dan retur akan memperbarui saldo stok secara otomatis.</div></aside>
    </div><div class="card panel" style="margin-top:16px"><div class="panel-head"><div><h2 class="panel-title">Riwayat pergerakan stok</h2><p class="panel-subtitle">Setiap perubahan memiliki referensi sumber: transaksi, retur, repack, atau penyesuaian</p></div><button class="text-link" data-action="stock-history">Lihat semua</button></div>
      <div class="table-wrap"><table><thead><tr><th>Waktu</th><th>Produk</th><th>Jenis perubahan</th><th>Referensi</th><th>Perubahan</th><th>Saldo akhir</th><th>Petugas</th></tr></thead><tbody>${stockLogRows(3)}</tbody></table></div></div>`;
}
function returnsPage() {
  const owner = role==="owner";
  const actions = owner ? button("＋ Ajukan Retur", "new-return") : "";
  const pendingRet = returns.filter(r=>r.status==="Menunggu");
  const month= todayISO().slice(0,7);
  const monthlyReturns=returns.filter(r=>(r.dateISO||toISODate(r.date)).startsWith(month)&&r.status==="Selesai");
  const monthQty=monthlyReturns.reduce((sum,r)=>sum+Number(r.qty||0),0);
  const monthValue=monthlyReturns.reduce((sum,r)=>sum+Number(r.qty||0)*Number(r.buy||0),0);
  const shown = returns.filter(r=>returnFilter==="all"||r.status===returnFilter);
  const processList = returns.slice(0,4).map((r,i)=>r.status==="Menunggu"
    ? `<div class="activity"><i class="activity-dot" style="background:var(--orange);box-shadow:0 0 0 4px var(--orange-soft)"></i><div class="activity-copy"><b>${esc(r.name)} · Batch ${esc(r.batchId||"—")} · ${r.qty} unit</b> pengajuan retur menunggu keputusan pemilik<small>${esc(r.date)} · Diajukan ${esc(r.by)}　${owner?`<button class="text-link" data-action="approve-return" data-index="${i}">Setujui & kurangi stok</button>`:""}</small></div></div>`
    : `<div class="activity"><i class="activity-dot"></i><div class="activity-copy"><b>${esc(r.name)} · ${r.qty} unit</b> retur ${esc(r.status.toLowerCase())}${r.status==="Selesai"?" · stok batch diperbarui":""}<small>${esc(r.date)} · ${esc(r.by)}${r.approvedBy?` · diproses ${esc(r.approvedBy)}`:""}</small></div></div>`).join("");
  const expiring=expiringBatches();
  const expiryRows=expiring.map(batch=>{
    const days=Math.ceil((new Date(batch.expiry+"T00:00:00")-new Date(todayISO()+"T00:00:00"))/86400000);
    const product=products.find(p=>p.name===batch.product);
    return `<tr><td><div class="product-name"><span class="product-thumb">${product?product.icon:"◈"}</span>${esc(batch.product)}</div></td><td>${esc(batch.id)}</td><td>${batch.stock} ${esc(product&&product.unit||"unit")}</td><td>${fmtDate(batch.expiry)}</td><td>${days<0?`${Math.abs(days)} hari lewat`:`${days} hari`}</td><td>${badge(days<0?"Kedaluwarsa":days<=7?"Segera":"Perhatian",days<=7?"danger":"warn")}</td></tr>`;
  }).join("")||'<tr><td colspan="6" class="empty-note">Tidak ada batch yang kedaluwarsa dalam 30 hari ke depan.</td></tr>';
  const sel = v => returnFilter===v ? "selected" : "";
  return `${heading("Retur & Kedaluwarsa", "Daftar batch mendekati kedaluwarsa terpisah dari pengajuan retur produk.", actions)}
    <div class="grid stats">${stat("Batch kedaluwarsa sekitar",`${expiring.length} batch`,"Sudah lewat 30 hari atau jatuh tempo 30 hari ke depan","◷")}${stat("Pengajuan menunggu",`${pendingRet.length} pengajuan`,"Perlu keputusan pemilik toko","↶")}${stat("Retur bulan ini",`${monthQty} unit`,"Retur selesai · "+month,"↩")}${stat("Nilai retur bulan ini",rupiah(monthValue),"Berdasarkan jumlah × harga beli","Rp")}</div>
    <section class="card panel"><div class="panel-head"><div><h2 class="panel-title">Batch kedaluwarsa / mendekati kedaluwarsa</h2><p class="panel-subtitle">Informasi kedaluwarsa tidak otomatis membuat pengajuan retur</p></div>${badge(`${expiring.length} batch`,expiring.length?"warn":"")}</div>
      <div class="table-wrap"><table><thead><tr><th>Produk</th><th>Batch</th><th>Jumlah</th><th>Kedaluwarsa</th><th>Sisa waktu</th><th>Status</th></tr></thead><tbody>${expiryRows}</tbody></table></div>
    </section>
    <div class="grid section-grid" style="margin-top:16px"><section class="card panel"><div class="panel-head"><div><h2 class="panel-title">Pengajuan retur</h2><p class="panel-subtitle">Keputusan tindak lanjut mengubah stok hanya saat disetujui</p></div></div>
      <div class="activity-list">${processList}</div>
      </section><section class="card panel"><div class="panel-head"><div><h2 class="panel-title">Alur pencatatan</h2><p class="panel-subtitle">Kedaluwarsa (4.1) · pengajuan dan tindak lanjut retur (4.2)</p></div></div><div class="notice">Pilih produk dan batch tertentu pada pengajuan retur. Stok batch tetap tersedia selama status menunggu.</div></section></div>
    <div class="card panel" style="margin-top:16px"><div class="panel-head"><div><h2 class="panel-title">Riwayat retur</h2><p class="panel-subtitle">Arsip pengajuan dan keputusan retur</p></div><select class="filter-select" data-retfilter><option value="all" ${sel("all")}>Semua status</option><option value="Menunggu" ${sel("Menunggu")}>Menunggu</option><option value="Selesai" ${sel("Selesai")}>Selesai</option><option value="Ditolak" ${sel("Ditolak")}>Ditolak</option></select></div><div class="table-wrap"><table><thead><tr><th>Tanggal</th><th>Produk</th><th>Batch</th><th>Jumlah</th><th>Alasan</th><th>Status retur</th><th>Diajukan oleh</th><th>Diproses oleh</th></tr></thead><tbody>${shown.map(r=>`<tr><td>${esc(r.date)}</td><td>${esc(r.name)}</td><td>${esc(r.batchId||"—")}</td><td>${r.qty} unit</td><td>${esc(r.reason)}</td><td>${badge(r.status,r.status==="Menunggu"?"warn":r.status==="Ditolak"?"danger":"")}</td><td>${esc(r.by)}</td><td>${esc(r.approvedBy||"—")}</td></tr>`).join("")||'<tr><td colspan="8" class="empty-note">Tidak ada data retur.</td></tr>'}</tbody></table></div></div>`;
}
function expenseStats(rows=expenses) {
  const approved=rows.filter(e=>e.status==="Disetujui");
  return {
    pending:rows.filter(e=>e.status==="Menunggu").length,
    approved:approved.length,
    rejected:rows.filter(e=>e.status==="Ditolak").length,
    total:approved.reduce((sum,e)=>sum+Number(e.amount||0),0)
  };
}
function expensesPage() {
  const owner = role==="owner";
  const f = expenseFilter;
  const periodLabel=`${f.from?fmtDate(f.from):"tanpa batas awal"} – ${f.to?fmtDate(f.to):"tanpa batas akhir"}`;
  const periodRows=expenses.filter(e=>(!f.from||e.date>=f.from)&&(!f.to||e.date<=f.to));
  const s=expenseStats(periodRows);
  const rows = periodRows.filter(e=>(f.status==="all"||e.status===f.status)&&(f.category==="all"||e.category===f.category));
  const sel = (k,v) => f[k]===v ? "selected" : "";
  const kind = { Menunggu:"warn", Disetujui:"", Ditolak:"danger" };
  return `${heading("Pengeluaran Operasional", owner ? "Tinjau pengajuan, verifikasi bukti, dan catat pengeluaran toko." : "Ajukan pengeluaran operasional dan pantau status persetujuan.", owner ? button("＋ Catat Pengeluaran", "new-expense") : button("＋ Ajukan Pengeluaran", "new-expense"))}
    <div class="grid stats">${stat("Total disetujui",rupiah(s.total),`Periode ${periodLabel}`,"↘")}${stat("Menunggu persetujuan",`${s.pending} pengajuan`,`Periode ${periodLabel}`,"◷")}${stat("Disetujui",`${s.approved} pengajuan`,`Periode ${periodLabel}`,"✓")}${stat("Ditolak",`${s.rejected} pengajuan`,`Periode ${periodLabel}`,"×")}</div>
    ${owner?(s.pending?`<div class="notice warn" style="margin-bottom:15px"><b>Perlu ditinjau:</b> Ada ${s.pending} pengajuan pengeluaran yang menunggu persetujuan Anda.</div>`:""):`<div class="notice" style="margin-bottom:15px">Setiap pengajuan akan dikirim ke Pemilik Toko untuk diverifikasi. Lampirkan bukti agar proses lebih cepat.</div>`}
    <div class="toolbar"><select class="filter-select" data-expfilter="status"><option value="all" ${sel("status","all")}>Semua status</option><option value="Menunggu" ${sel("status","Menunggu")}>Menunggu Persetujuan</option><option value="Disetujui" ${sel("status","Disetujui")}>Disetujui</option><option value="Ditolak" ${sel("status","Ditolak")}>Ditolak</option></select><select class="filter-select" data-expfilter="category"><option value="all" ${sel("category","all")}>Semua kategori</option><option value="Operasional" ${sel("category","Operasional")}>Operasional</option><option value="Perlengkapan" ${sel("category","Perlengkapan")}>Perlengkapan</option><option value="Logistik" ${sel("category","Logistik")}>Logistik</option><option value="Lainnya" ${sel("category","Lainnya")}>Lainnya</option></select><div class="toolbar-spacer"></div><input class="date-input" type="date" value="${f.from}" data-expfilter="from"><span>—</span><input class="date-input" type="date" value="${f.to}" data-expfilter="to"></div>
    <div class="card table-card"><div class="table-wrap"><table><thead><tr><th>Tanggal</th><th>Rincian pengeluaran</th><th>Kategori</th><th>Dicatat oleh</th><th>Diputuskan oleh</th><th>Nominal</th><th>Keputusan / alasan</th><th>Status</th>${owner?'<th>Aksi</th>':''}</tr></thead><tbody>
    ${rows.map(e=>`<tr><td>${fmtDate(e.date)}</td><td><b>${esc(e.title)}</b><small class="product-meta">${esc(e.note)}</small></td><td>${esc(e.category)}</td><td>${esc(e.by)}</td><td>${esc(e.approvedBy||"—")}</td><td><b>${rupiah(e.amount)}</b></td><td>${e.status==="Ditolak"?esc(e.rejectionReason||"Alasan belum dicatat"):e.file?`<button class="text-link" data-action="view-proof" data-id="${e.id}">Lihat ${esc(e.file)} ↗</button>`:"—"}</td><td>${badge(e.status,kind[e.status])}</td>${owner?(e.status==="Menunggu"?`<td><button class="text-link" data-action="review-expense" data-id="${e.id}">Tinjau</button></td>`:'<td>—</td>'):''}</tr>`).join("")||`<tr><td colspan="${owner?9:8}" class="empty-note">Tidak ada pengeluaran sesuai filter.</td></tr>`}
    </tbody></table></div><div class="table-footer"><span>Menampilkan ${rows.length} pengeluaran</span><span>Total diajukan periode <b style="color:var(--ink)">${rupiah(rows.reduce((n,e)=>n+e.amount,0))}</b></span></div></div>`;
}
function stockLogRows(limit) {
  return stockLog.slice(0,limit).map(l=>`<tr><td>${esc(l.time)}</td><td>${esc(l.name)}</td><td>${badge(l.type,l.kind)}</td><td>${esc(l.reference||"—")}${l.batchId?`<small class="product-meta">Batch ${esc(l.batchId)}${Number.isFinite(l.before)?` · ${l.before} → ${l.after} unit`:""}</small>`:""}${l.batchIds?`<small class="product-meta">Batch: ${l.batchIds.map(item=>`${esc(item.batchId)} (${item.quantity})`).join(", ")}</small>`:""}${l.reason?`<small class="product-meta">${esc(l.reason)}</small>`:""}</td><td>${esc(l.change)}</td><td>${l.balance} unit</td><td>${esc(l.by)}</td></tr>`).join("")||'<tr><td colspan="7" class="empty-note">Belum ada riwayat stok.</td></tr>';
}
function saleRows(q) {
  q = (q||"").toLowerCase();
  return products.filter(p=>p.stock>0&&p.status==="Aktif"&&p.name.toLowerCase().includes(q)).map(p=>`<tr><td><div class="product-name"><span class="product-thumb">${p.icon}</span><span>${esc(p.name)}<small class="product-meta">Harga per ${esc(p.unit||"unit")}</small></span></div></td><td>${rupiah(p.price)}</td><td>${p.stock} ${esc(p.unit||"unit")}</td><td><button class="btn btn-light btn-sm" data-action="add-cart" data-name="${esc(p.name)}">＋ Tambah</button></td></tr>`).join("")||'<tr><td colspan="4" class="empty-note">Produk tidak ditemukan.</td></tr>';
}
function reportData(from=reportFilter.from,to=reportFilter.to) {
  const inPeriod=date=>{const iso=toISODate(date);return !!iso&&(!from||iso>=from)&&(!to||iso<=to);};
  const sales=salesLog.filter(s=>inPeriod(s.date));
  const periodExpenses=expenses.filter(e=>inPeriod(e.date));
  const periodReturns=returns.filter(r=>r.status==="Selesai"&&inPeriod(r.dateISO||r.date));
  const approvedExpenses=periodExpenses.filter(e=>e.status==="Disetujui");
  return {
    sales,
    salesTotal:sales.reduce((sum,s)=>sum+Number(s.total||0),0),
    periodExpenses,
    approvedExpenses,
    expenseTotal:approvedExpenses.reduce((sum,e)=>sum+Number(e.amount||0),0),
    returns:periodReturns,
    returnQty:periodReturns.reduce((sum,r)=>sum+Number(r.qty||0),0),
    returnValue:periodReturns.reduce((sum,r)=>sum+Number(r.qty||0)*Number(r.buy||0),0)
  };
}
function reportsPage() {
  const d=reportData(), period=`${fmtDate(reportFilter.from)} – ${fmtDate(reportFilter.to)}`;
  const average=d.sales.length?Math.round(d.salesTotal/d.sales.length):0;
  const rows=[
    ["Laporan penjualan · DS2 Transaksi Penjualan",`${d.sales.length} transaksi`,rupiah(d.salesTotal)],
    ["Laporan retur · DS4 Data Retur Produk",`${d.returnQty} unit · ${d.returns.length} pengajuan selesai`,rupiah(d.returnValue)],
    ["Laporan pengeluaran · DS5 Pengeluaran Operasional",`${d.approvedExpenses.length} disetujui dari ${d.periodExpenses.length} pengajuan`,rupiah(d.expenseTotal)]
  ];
  return `${heading("Laporan Toko", "Laporan penjualan, retur, dan pengeluaran dihitung dari data transaksi sesuai periode.", `${button("Cetak Laporan", "print-report", "light")} ${button("↓ Export CSV", "export-report")}`)}
    <div class="toolbar"><label style="font-size:10px;color:var(--muted)">Periode laporan</label><input class="date-input" id="report-from" type="date" value="${reportFilter.from}"><span>—</span><input class="date-input" id="report-to" type="date" value="${reportFilter.to}"><button class="btn btn-light" data-action="apply-report">Terapkan</button></div>
    <div class="grid stats">${stat("Penjualan",rupiah(d.salesTotal),`${d.sales.length} transaksi · ${period} · sumber DS2`,"↗")}${stat("Transaksi",d.sales.length,`Rata-rata ${rupiah(average)} · ${period}`,"▣")}${stat("Pengeluaran disetujui",rupiah(d.expenseTotal),`${d.approvedExpenses.length} disetujui · ${period} · sumber DS5`,"↘")}${stat("Retur selesai",`${d.returnQty} unit`,`${d.returns.length} catatan · ${period} · sumber DS4`,"↶")}</div>
    <div class="grid dashboard-grid"><section class="card panel"><div class="panel-head"><div><h2 class="panel-title">Hasil laporan toko</h2><p class="panel-subtitle">Periode ${period}</p></div>${badge("DS2 · DS4 · DS5","info")}</div>
      <div class="table-wrap"><table><thead><tr><th>Laporan / sumber data</th><th>Jumlah data</th><th>Nilai pada periode</th><th>Periode</th></tr></thead><tbody>${rows.map(row=>`<tr><td><b>${row[0]}</b></td><td>${row[1]}</td><td>${row[2]}</td><td>${period}</td></tr>`).join("")}<tr><td><b>Snapshot persediaan saat ini</b></td><td>${products.length} produk</td><td>${products.filter(p=>p.stock<=p.min).length} stok kritis</td><td>${fmtDate(todayISO())} · saat ini</td></tr></tbody></table></div>
      </section><section class="card panel"><div class="panel-head"><div><h2 class="panel-title">Ringkasan periode</h2><p class="panel-subtitle">${period}</p></div></div><div class="activity-list"><div class="activity"><i class="activity-dot"></i><div class="activity-copy">Penjualan bersih<b style="display:block">${rupiah(d.salesTotal)}</b><small>DS2 · ${d.sales.length} transaksi</small></div></div><div class="activity"><i class="activity-dot" style="background:var(--orange);box-shadow:0 0 0 4px var(--orange-soft)"></i><div class="activity-copy">Retur selesai<b style="display:block">${d.returnQty} unit · ${rupiah(d.returnValue)}</b><small>DS4 · ${d.returns.length} pengajuan</small></div></div><div class="activity"><i class="activity-dot" style="background:var(--blue);box-shadow:0 0 0 4px var(--blue-soft)"></i><div class="activity-copy">Pengeluaran disetujui<b style="display:block">${rupiah(d.expenseTotal)}</b><small>DS5 · ${d.approvedExpenses.length} pengajuan</small></div></div></div></section></div>`;
}
function render() {
  if(role==="cashier"&&activePage==="products")activePage="inventory";
  if(role==="cashier"&&["returns","reports"].includes(activePage))activePage="dashboard";
  document.querySelectorAll(".nav-item").forEach(el => el.classList.toggle("active", el.dataset.page===activePage));
  document.querySelectorAll(".owner-only").forEach(el => el.hidden = role!=="owner");
  document.getElementById("crumb-title").textContent = titles[activePage];
  document.getElementById("sidebar-role").textContent = role==="owner" ? "Pemilik Toko" : "Kasir";
  const page = { dashboard, products:productsPage, sales:salesPage, inventory:inventoryPage, returns:returnsPage, expenses:expensesPage, reports:reportsPage }[activePage];
  document.getElementById("expense-nav-count").textContent = expenses.filter(e=>e.status==="Menunggu").length;
  document.getElementById("inventory-nav-count").textContent = products.filter(p=>p.stock<=p.min).length;
  content.innerHTML = page();
  if(activePage==="products") bindProductFilters();
  if(activePage==="inventory") bindStockFilter();
  if(activePage==="sales") bindSaleSearch();
  document.getElementById("sidebar").classList.remove("open");
}
function bindProductFilters() {
  const search=document.getElementById("product-search"), filter=document.getElementById("product-filter");
  const update=()=>{ const q=search.value.toLowerCase(); const f=filter.value; const rows=products.filter(p=>(p.name.toLowerCase().includes(q)||p.category.toLowerCase().includes(q))&&(f==="all"||(f==="low"?p.stock<=p.min:p.status===f))); document.getElementById("product-table").innerHTML=productTable(rows); };
  search.addEventListener("input",update); filter.addEventListener("change",update);
}
function stockRowsFiltered() {
  const q=document.getElementById("stock-search").value.toLowerCase(), cat=document.getElementById("stock-category").value.toLowerCase();
  return products.filter(p=>(p.name.toLowerCase().includes(q)||p.category.toLowerCase().includes(q))&&(!cat||p.category.toLowerCase().includes(cat)));
}
function bindStockFilter() {
  const search=document.getElementById("stock-search"), category=document.getElementById("stock-category");
  const update=()=>{const rows=stockRowsFiltered();document.getElementById("stock-table").innerHTML=role==="owner"?productTable(rows):stockTable(rows);};
  search.addEventListener("input",update); category.addEventListener("change",update);
}
let cart={};
function syncCart() {
  Object.keys(cart).forEach(name=>{
    const p=products.find(x=>x.name===name);
    if(!p||p.status!=="Aktif"||p.stock<=0){delete cart[name];return;}
    cart[name].price=p.price;
    if(cart[name].qty>p.stock)cart[name].qty=p.stock;
  });
}
const cartTotal=()=>Object.values(cart).reduce((n,v)=>n+v.qty*v.price,0);
function bindSaleSearch() {
  const search=document.getElementById("sale-search");
  search.addEventListener("input",()=>{document.getElementById("sale-products").innerHTML=saleRows(search.value);});
  updateCart();
}
function updateCart() {
  const lineRoot=document.getElementById("cart-lines"); if(!lineRoot)return;
  syncCart();
  const lines=Object.entries(cart);
  const quantity=lines.reduce((n,[,v])=>n+v.qty,0);
  const total=cartTotal();
  document.getElementById("cart-count").textContent=`${quantity} item`;
  document.getElementById("cart-subtotal").textContent=rupiah(total);
  document.getElementById("cart-total").textContent=rupiah(total);
  lineRoot.innerHTML=lines.length?lines.map(([name,v])=>`<div style="display:flex;align-items:center;gap:8px;padding:8px 0;border-bottom:1px solid var(--line);font-size:10px"><span style="flex:1"><b>${esc(name)}</b><small class="product-meta">${rupiah(v.price)} × ${v.qty} unit = ${rupiah(v.price*v.qty)}</small></span><button class="text-link" data-action="cart-minus" data-name="${esc(name)}" aria-label="Kurangi jumlah ${esc(name)}">−</button><b aria-label="Jumlah ${v.qty} unit">${v.qty} unit</b><button class="text-link" data-action="cart-plus" data-name="${esc(name)}" aria-label="Tambah jumlah ${esc(name)}">＋</button><b style="min-width:73px;text-align:right">${rupiah(v.qty*v.price)}</b></div>`).join(""):'<div class="empty-note">Belum ada produk dipilih.<br><small>Pilih produk di sebelah kiri untuk memulai.</small></div>';
  document.getElementById("pay-button").innerHTML=button("Lanjut ke Pembayaran →","checkout","primary",quantity?"":"disabled");
}
function toast(message) {
  const root=document.getElementById("toast-root");
  root.innerHTML=`<div class="toast"><span class="toast-icon">✓</span><span>${esc(message)}</span></div>`;
  clearTimeout(window.toastTimer); window.toastTimer=setTimeout(()=>root.innerHTML="",3200);
}
function closeModal() { document.getElementById("overlay-root").innerHTML=""; }
function openModal(title, subtitle, body) {
  document.getElementById("overlay-root").innerHTML=`<div class="modal-backdrop" id="modal-backdrop"><section class="modal" role="dialog" aria-modal="true" aria-label="${esc(title)}"><div class="modal-head"><div><h2>${title}</h2><p>${subtitle}</p></div><button class="close-modal" data-action="close-modal" aria-label="Tutup">×</button></div><div class="modal-body">${body}</div></section></div>`;
}
const input=(label,name,placeholder="",type="text",opts="")=>`<div class="field"><label for="${name}">${label}</label><input id="${name}" name="${name}" type="${type}" placeholder="${placeholder}" ${opts}></div>`;
const productOptions=()=>products.map(p=>`<option value="${esc(p.name)}">${esc(p.name)}</option>`).join("");
function batchesForProduct(name, includeEmpty=false) {
  return productBatches(name).filter(batch=>includeEmpty||batch.stock>0);
}
function productBatchOptions(name, includeEmpty=false) {
  return batchesForProduct(name,includeEmpty).map(batch=>`<option value="${esc(batch.id)}">${esc(batch.id)} · ${batch.stock} unit · kedaluwarsa ${fmtDate(batch.expiry)}</option>`).join("");
}
function productModal() {
  openModal("Tambah produk baru","Kategori dan satuan disimpan terpisah. Stok awal dicatat sebagai batch produk.",`<form id="product-form"><div class="form-grid">${input("Nama produk","product-name-input","Contoh: Tepung Terigu Premium")}<div class="field"><label for="product-category">Kategori</label><select id="product-category" name="category" required><option value="">Pilih kategori</option><option>Bahan kue</option><option>Cokelat</option><option>Dairy</option><option>Bumbu</option><option>Dekorasi</option><option>Lainnya</option></select></div>${input("Satuan","product-unit","Contoh: 1 kg, 250 gr, botol")}${input("Harga beli","buy-price","Contoh: 12000","number",'min="0"')}${input("Harga jual","sell-price","Contoh: 15000","number",'min="0"')}${input("Stok awal","initial-stock","Jumlah unit","number",'min="0" value="0"')}${input("Batas stok minimum","min-stock","Contoh: 5","number",'min="0" value="0"')}<div class="field full"><label>Batch awal (wajib jika stok awal lebih dari 0)</label><div class="form-grid">${input("Nomor batch","initial-batch-id","Contoh: LOT-2026-001")}${input("Tanggal kedaluwarsa batch","expiry-date","","date")}</div></div><div class="field"><label>Status aktif produk</label><select name="status"><option>Aktif</option><option>Nonaktif</option></select></div></div><div class="form-actions"><button type="button" class="btn btn-light" data-action="close-modal">Batal</button><button class="btn btn-primary" type="submit">Simpan Produk</button></div></form>`);
}
function paymentModal() {
  syncCart();
  const total=cartTotal();
  if(!total){toast("Keranjang masih kosong.");updateCart();return;}
  openModal("Proses pembayaran","Transaksi hanya akan lunas setelah pembayaran memenuhi total tagihan.",`<div class="notice" style="margin-bottom:15px">Total tagihan <b style="margin-left:auto">${rupiah(total)}</b></div><form id="payment-form"><div class="form-grid"><div class="field"><label>Metode pembayaran</label><select id="payment-method"><option>Tunai</option><option>QRIS</option><option>Transfer bank</option></select></div>${input("Nominal diterima","amount-paid",String(total),"number",`value="${total}" min="0" required`)}</div><div class="notice warn" id="change-due" role="status" style="margin-top:13px">Kembalian <b style="margin-left:auto">${rupiah(0)}</b></div><div class="form-actions"><button type="button" class="btn btn-light" data-action="close-modal">Kembali</button><button class="btn btn-primary" id="submit-payment" type="submit">✓ Tandai Lunas</button></div></form>`);
  const amount=document.getElementById("amount-paid");
  const updatePayment=()=>{
    const paid=Number(amount.value), sufficient=Number.isFinite(paid)&&paid>=total;
    document.getElementById("change-due").innerHTML=sufficient?`Kembalian <b style="margin-left:auto">${rupiah(paid-total)}</b>`:`Pembayaran kurang ${rupiah(Math.max(0,total-(Number.isFinite(paid)?paid:0)))}`;
    document.getElementById("submit-payment").disabled=!sufficient;
  };
  amount.addEventListener("input",updatePayment);updatePayment();
}
function newExpenseModal() {
  openModal("Ajukan pengeluaran","Pencatat dan pengaju adalah pengguna yang sedang masuk. Pemilik mencatat keputusan persetujuan.",`<form id="expense-form"><div class="form-grid">${input("Nominal pengeluaran","expense-amount","Contoh: 85000","number",'min="1" required')}<div class="field"><label for="expense-category">Kategori</label><select id="expense-category" required><option>Operasional</option><option>Perlengkapan</option><option>Logistik</option><option>Lainnya</option></select></div><div class="field full"><label for="expense-note">Rincian pengeluaran</label><textarea id="expense-note" required placeholder="Jelaskan kebutuhan atau keperluan pengeluaran"></textarea></div><div class="field full"><label for="expense-file">Lampiran bukti pengeluaran</label><input type="file" id="expense-file" accept="image/*,.pdf"><span class="field-help">Nama file dicatat sebagai referensi lampiran.</span></div></div><div class="form-actions"><button type="button" class="btn btn-light" data-action="close-modal">Batal</button><button type="submit" class="btn btn-primary">Kirim Pengajuan</button></div></form>`);
}
function adjustModal() {
  const first=products[0];
  openModal("Penyesuaian persediaan","Pilih batch. Saldo sebelum/sesudah dan alasan akan dicatat sebagai riwayat.",`<form id="adjust-form"><div class="form-grid"><div class="field full"><label>Produk</label><select id="adjust-product">${productOptions()}</select></div><div class="field full"><label>Batch</label><select id="adjust-batch">${productBatchOptions(first.name,true)}<option value="__new">＋ Buat batch baru</option></select></div><div class="field"><label>Saldo batch saat ini</label><input id="current-stock" readonly></div>${input("Saldo batch setelah penyesuaian","new-stock","Jumlah unit","number",'min="0"')}<div class="field full" id="new-batch-fields" hidden><div class="form-grid">${input("Nomor batch baru","adjust-batch-id","Contoh: LOT-2026-002")}${input("Tanggal kedaluwarsa","adjust-expiry","","date")}</div></div><div class="field full"><label for="adjust-reason">Alasan perubahan</label><textarea id="adjust-reason" required placeholder="Contoh: hasil hitung fisik berbeda dengan sistem"></textarea></div></div><div class="notice" style="margin-top:13px">Perubahan batch <b id="stock-delta" style="margin-left:auto">0 unit</b></div><div class="form-actions"><button type="button" class="btn btn-light" data-action="close-modal">Batal</button><button type="submit" class="btn btn-primary">Simpan Penyesuaian</button></div></form>`);
  const select=document.getElementById("adjust-product"), batchSelectEl=document.getElementById("adjust-batch"), current=document.getElementById("current-stock"), next=document.getElementById("new-stock"), delta=document.getElementById("stock-delta");
  const update=()=>{
    const batch=batches.find(item=>item.id===batchSelectEl.value);
    const stock=batch?batch.stock:0;
    current.value=stock+" unit";
    document.getElementById("new-batch-fields").hidden=batchSelectEl.value!=="__new";
    if(batchSelectEl.value==="__new"){current.value="0 unit";if(next.value==="0")next.value="";}
    else if(next.value==="")next.value=stock;
    const d=Number(next.value||0)-stock;
    delta.textContent=(d>=0?"+":"")+d+" unit";
  };
  select.addEventListener("change",()=>{
    batchSelectEl.innerHTML=productBatchOptions(select.value,true)+'<option value="__new">＋ Buat batch baru</option>';
    next.value="";
    update();
  });
  batchSelectEl.addEventListener("change",()=>{next.value="";update();});
  next.addEventListener("input",update);update();
}
function repackModal() {
  const source=products.find(p=>p.stock>0)||products[0];
  const outputOptions=products.filter(p=>p.name!==source.name).map(p=>`<option value="${esc(p.name)}">${esc(p.name)}</option>`).join("");
  openModal("Pencatatan repack","Stok batch asal dikurangi dan batch produk hasil ditambahkan sebagai satu transaksi.",`<form id="repack-form"><div class="form-grid"><div class="field full"><label>Produk asal</label><select id="repack-product">${productOptions()}</select></div><div class="field full"><label>Batch asal</label><select id="repack-batch">${productBatchOptions(source.name)}</select></div><div class="field"><label>Stok batch asal</label><input id="repack-balance" readonly></div>${input("Jumlah yang digunakan","source-qty","Jumlah unit","number",'min="1"')}<div class="field full"><label>Produk hasil</label><select id="repack-result-product">${outputOptions}</select></div>${input("Jumlah hasil repack","pack-output","Jumlah unit","number",'min="1"')}</div><div class="notice" style="margin-top:13px">Batch hasil mengikuti tanggal kedaluwarsa batch sumber.</div><div class="form-actions"><button type="button" class="btn btn-light" data-action="close-modal">Batal</button><button type="submit" class="btn btn-primary">Simpan Repack</button></div></form>`);
  const select=document.getElementById("repack-product"), batch=document.getElementById("repack-batch"), balance=document.getElementById("repack-balance"), output=document.getElementById("repack-result-product");
  const updateOutput=()=>{
    const previous=output.value;
    output.innerHTML=products.filter(p=>p.name!==select.value).map(p=>`<option value="${esc(p.name)}">${esc(p.name)}</option>`).join("");
    if(products.some(p=>p.name===previous&&p.name!==select.value))output.value=previous;
  };
  const update=()=>{const item=batches.find(x=>x.id===batch.value);balance.value=item?item.stock+" unit":"Tidak ada stok";};
  select.addEventListener("change",()=>{batch.innerHTML=productBatchOptions(select.value);updateOutput();update();});
  batch.addEventListener("change",update);update();
}
function priceModal() {
  openModal("Ubah harga produk","Pilih produk dan tetapkan harga jual terbaru.",`<form id="price-form"><div class="form-grid"><div class="field full"><label>Produk</label><select id="price-product-select">${productOptions()}</select></div><div class="field"><label>Harga beli saat ini</label><input id="current-buy" readonly></div><div class="field"><label>Harga jual saat ini</label><input id="current-price" readonly></div>${input("Harga jual baru","new-price","Contoh: 15000","number",'min="0"')}</div><div class="form-actions"><button type="button" class="btn btn-light" data-action="close-modal">Batal</button><button type="submit" class="btn btn-primary">Simpan Harga</button></div></form>`);
  const select=document.getElementById("price-product-select");
  const update=()=>{const p=products.find(x=>x.name===select.value);document.getElementById("current-buy").value=rupiah(p.buy);document.getElementById("current-price").value=rupiah(p.price);document.getElementById("new-price").value=p.price;};
  select.addEventListener("change",update);update();
}
function returnModal() {
  const product=products.find(p=>availableBatches(p.name).length)||products[0];
  openModal("Ajukan retur produk","Pengajuan dicatat terlebih dahulu. Stok batch berkurang setelah pengajuan ditindaklanjuti.",`<form id="return-form"><div class="form-grid"><div class="field full"><label>Produk</label><select id="return-product">${productOptions()}</select></div><div class="field full"><label>Batch produk</label><select id="return-batch">${productBatchOptions(product.name)}</select></div>${input("Jumlah retur","return-qty","Jumlah unit","number",'min="1"')}<div class="field full"><label for="return-reason">Alasan retur</label><textarea id="return-reason" required placeholder="Produk rusak, mendekati kedaluwarsa, dan lain-lain"></textarea></div></div><div class="form-actions"><button type="button" class="btn btn-light" data-action="close-modal">Batal</button><button type="submit" class="btn btn-primary">Kirim Pengajuan Retur</button></div></form>`);
  const productSelect=document.getElementById("return-product"), batch=document.getElementById("return-batch");
  productSelect.addEventListener("change",()=>{batch.innerHTML=productBatchOptions(productSelect.value);});
}
function exportCSV() {
  const d=reportData();
  const period=`${reportFilter.from}_${reportFilter.to}`;
  const rows=[
    ["Laporan Lotus",`Periode ${fmtDate(reportFilter.from)} – ${fmtDate(reportFilter.to)}`],
    [],
    ["Penjualan · DS2"],
    ["Tanggal","Nomor transaksi","Kasir","Jumlah item","Total","Pembayaran","Nominal diterima","Kembalian"],
    ...d.sales.map(s=>[s.date,s.no,s.by,(s.details||[]).reduce((sum,item)=>sum+Number(item.quantity||0),0),s.total,s.method,s.paid??s.total,s.change??0]),
    [],
    ["Retur · DS4"],
    ["Tanggal","Produk","Batch","Jumlah","Alasan","Status","Diajukan oleh","Diproses oleh"],
    ...d.returns.map(r=>[r.dateISO||toISODate(r.date),r.name,r.batchId||"",r.qty,r.reason,r.status,r.by,r.approvedBy||""]),
    [],
    ["Pengeluaran · DS5"],
    ["Tanggal","Rincian","Kategori","Dicatat oleh","Disetujui oleh","Nominal","Status","Alasan penolakan"],
    ...d.periodExpenses.map(e=>[e.date,e.title,e.category,e.by,e.approvedBy||"",e.amount,e.status,e.rejectionReason||""]),
    [],
    ["Produk · snapshot saat ini","Kategori","Satuan","Harga beli","Harga jual","Stok","Min. stok","Status aktif"],
    ...products.map(p=>[p.name,p.category,p.unit||"unit",p.buy,p.price,p.stock,p.min,p.status])
  ];
  const csv="\ufeff"+rows.map(r=>r.map(c=>`"${String(c).replace(/"/g,'""')}"`).join(",")).join("\r\n");
  const a=document.createElement("a");
  a.href=URL.createObjectURL(new Blob([csv],{type:"text/csv;charset=utf-8"}));
  a.download=`laporan-toko-lotus-${period}.csv`;
  document.body.appendChild(a);a.click();a.remove();
  setTimeout(()=>URL.revokeObjectURL(a.href),1000);
}
function handleAction(action, el) {
  const name=el.dataset.name;
  if(action==="add-product") productModal();
  if(action==="new-sale") {activePage="sales";render();}
  if(action==="add-cart") {const p=products.find(x=>x.name===name);if(!p)return;cart[name]=cart[name]||{qty:0,price:p.price};if(cart[name].qty<p.stock)cart[name].qty++;else toast("Jumlah melebihi stok yang tersedia.");updateCart();}
  if(action==="cart-plus") {const p=products.find(x=>x.name===name);if(!p||!cart[name])return;if(cart[name].qty<p.stock)cart[name].qty++;else toast("Jumlah melebihi stok yang tersedia.");updateCart();}
  if(action==="cart-minus") {if(!cart[name])return;cart[name].qty--;if(cart[name].qty<=0)delete cart[name];updateCart();}
  if(action==="checkout") paymentModal();
  if(action==="close-modal") closeModal();
  if(action==="new-expense") newExpenseModal();
  if(action==="adjust-stock") adjustModal();
  if(action==="repack") repackModal();
  if(action==="price-product") priceModal();
  if(action==="edit-product") {
    const p=products.find(x=>x.name===name); if(!p)return;
    openModal("Kelola produk",esc(name),`<div class="notice">Status aktif menentukan apakah produk dapat dijual. Kondisi stok dihitung terpisah dari stok saat ini dan batas minimum.</div><div class="form-grid" style="margin-top:15px"><div class="field"><label>Status aktif produk</label><select id="status-select"><option ${p.status==="Aktif"?"selected":""}>Aktif</option><option ${p.status==="Nonaktif"?"selected":""}>Nonaktif</option></select></div><div class="field"><label>Harga jual</label><input value="${rupiah(p.price)}" readonly></div></div><div class="form-actions"><button class="btn btn-light" data-action="close-modal">Batal</button><button class="btn btn-primary" data-action="save-status" data-name="${esc(name)}">Simpan Status</button></div>`);
  }
  if(action==="save-status") {const p=products.find(x=>x.name===name);if(!p)return;p.status=document.getElementById("status-select").value;closeModal();render();toast(`Status kelola ${p.name} berhasil diperbarui.`);}
  if(action==="new-return") returnModal();
  if(action==="approve-return") {
    const r=returns[Number(el.dataset.index)];
    if(!r||r.status!=="Menunggu")return;
    const batch=batches.find(item=>item.id===r.batchId);
    if(!batch||batch.stock<r.qty){toast("Stok batch tidak mencukupi untuk menyelesaikan retur.");return;}
    const reference=`RET-${String(returns.length).padStart(4,"0")}`;
    const before=batch.stock;
    batch.stock-=r.qty;syncProductStock(r.name);
    r.status="Selesai";r.approvedBy=staff();r.approvedById=staffId();r.reference=reference;
    const history=logStock(r.name,"Retur","warn",-r.qty,productStock(r.name),reference);
    history.batchId=batch.id;history.before=before;history.after=batch.stock;history.reason=r.reason;
    render();toast(`Retur ${r.name} disetujui. Stok batch ${batch.id} telah dikurangi.`);
  }
  if(action==="review-expense") {
    const e=expenses.find(x=>x.id===Number(el.dataset.id)); if(!e)return;
    openModal("Verifikasi pengeluaran",`${esc(e.title)} · dicatat ${esc(e.by)}, ${fmtDate(e.date)}`,`<div class="notice warn">Nominal <b style="margin-left:auto">${rupiah(e.amount)}</b></div><p style="font-size:11px;color:var(--muted);line-height:1.6">${esc(e.note)}${e.file?` · Lampiran ${esc(e.file)}`:""}</p><p style="font-size:10px;color:var(--muted)">Keputusan akan dicatat atas nama ${esc(staff())}.</p><div class="form-actions"><button class="btn btn-danger" data-action="reject-expense" data-id="${e.id}">Tolak</button><button class="btn btn-primary" data-action="approve-expense" data-id="${e.id}">Setujui Pengeluaran</button></div>`);
  }
  if(action==="reject-expense") {
    const e=expenses.find(x=>x.id===Number(el.dataset.id));if(!e||e.status!=="Menunggu")return;
    openModal("Tolak pengeluaran",`${esc(e.title)} · alasan wajib dicatat`, `<form id="reject-expense-form"><input type="hidden" id="reject-expense-id" value="${e.id}"><div class="field"><label for="rejection-reason">Alasan penolakan</label><textarea id="rejection-reason" required placeholder="Jelaskan alasan pengajuan ditolak"></textarea></div><div class="form-actions"><button type="button" class="btn btn-light" data-action="review-expense" data-id="${e.id}">Kembali</button><button type="submit" class="btn btn-danger">Simpan Penolakan</button></div></form>`);
  }
  if(action==="approve-expense") {
    const e=expenses.find(x=>x.id===Number(el.dataset.id)); if(!e||e.status!=="Menunggu")return;
    e.status="Disetujui";e.approvedBy=staff();e.approvedById=staffId();e.approvedAt=todayISO();e.rejectionReason="";
    closeModal();render();toast(`Pengeluaran disetujui oleh ${e.approvedBy}.`);
  }
  if(action==="view-proof") {
    const e=expenses.find(x=>x.id===Number(el.dataset.id));
    openModal("Bukti pengeluaran",`Lampiran transaksi · ${e?fmtDate(e.date):"02 Desember 2026"}`,`<div class="notice">🧾　${e&&e.file?`Bukti <b>${esc(e.file)}</b> tersimpan dan siap ditinjau pemilik toko.`:"Bukti pengeluaran tersimpan dan siap ditinjau pemilik toko."}</div>`);
  }
  if(action==="stock-history") openModal("Riwayat stok","Sumber perubahan dan referensi penelusuran riwayat",`<div class="table-wrap"><table><thead><tr><th>Waktu</th><th>Produk</th><th>Jenis</th><th>Referensi</th><th>Perubahan</th><th>Saldo akhir</th><th>Petugas</th></tr></thead><tbody>${stockLogRows(stockLog.length)}</tbody></table></div>`);
  if(action==="repack-history") openModal("Riwayat transaksi repack","Produk asal/hasil, jumlah, batch, tanggal, dan petugas",`<div class="table-wrap"><table><thead><tr><th>Referensi</th><th>Tanggal</th><th>Produk asal</th><th>Batch asal</th><th>Jumlah dipakai</th><th>Produk hasil</th><th>Batch hasil</th><th>Jumlah hasil</th><th>Petugas</th></tr></thead><tbody>${repackTransactions.map(item=>`<tr><td>${esc(item.id)}</td><td>${fmtDate(item.date)}</td><td>${esc(item.sourceProduct)}</td><td>${esc(item.sourceBatch)}</td><td>${item.usedQty}</td><td>${esc(item.resultProduct)}</td><td>${esc(item.resultBatch)}</td><td>${item.producedQty}</td><td>${esc(item.by)}</td></tr>`).join("")||'<tr><td colspan="9" class="empty-note">Belum ada transaksi repack.</td></tr>'}</tbody></table></div>`);
  if(action==="archive-sales") openModal("Arsip transaksi","Penjualan berhasil diproses · pilih rincian untuk melihat detail",`<div class="table-wrap"><table><thead><tr><th>Tanggal</th><th>No. transaksi</th><th>Kasir</th><th>Metode</th><th>Total</th><th></th></tr></thead><tbody>${salesLog.map((s,i)=>`<tr><td>${fmtDate(s.date||todayISO())} · ${esc(s.time)}</td><td><b>${esc(s.no)}</b></td><td>${esc(s.by)}</td><td>${esc(s.method)}</td><td>${rupiah(s.total)}</td><td><button class="text-link" data-action="sale-details" data-index="${i}">Rincian</button></td></tr>`).join("")||'<tr><td colspan="6" class="empty-note">Belum ada transaksi.</td></tr>'}</tbody></table></div>`);
  if(action==="sale-details") {
    const s=salesLog[Number(el.dataset.index)];if(!s)return;
    openModal(`Transaksi ${esc(s.no)}`,`${fmtDate(s.date||todayISO())} · ${esc(s.time)} · Kasir ${esc(s.by)}`,`<div class="table-wrap"><table><thead><tr><th>Produk</th><th>Jumlah</th><th>Harga satuan</th><th>Subtotal</th></tr></thead><tbody>${(s.details||[]).map(item=>`<tr><td>${esc(item.product)}</td><td>${item.quantity}</td><td>${rupiah(item.unitPrice)}</td><td>${rupiah(item.subtotal)}</td></tr>`).join("")||'<tr><td colspan="4" class="empty-note">Rincian tidak tersedia untuk transaksi lama.</td></tr>'}</tbody><tfoot><tr><th colspan="3">Total tagihan</th><th>${rupiah(s.total)}</th></tr><tr><td colspan="3">Bayar · ${esc(s.method)}</td><td>${rupiah(s.paid??s.total)}</td></tr><tr><td colspan="3">Kembalian</td><td>${rupiah(s.change??0)}</td></tr></tfoot></table></div>`);
  }
  if(action==="apply-report") {
    const from=document.getElementById("report-from").value, to=document.getElementById("report-to").value;
    if(!from||!to||from>to){toast("Periode laporan tidak valid. Pastikan tanggal awal tidak melebihi tanggal akhir.");return;}
    reportFilter={from,to};render();toast("Laporan disusun ulang dari DS2, DS4, dan DS5 sesuai periode.");
  }
  if(action==="export-report") {exportCSV();toast("Laporan toko berhasil diekspor ke CSV.");}
  if(action==="print-report") {toast("Laporan dikirim ke dialog cetak.");window.print();}
  if(action==="print-receipt") {document.body.classList.add("receipt-print");window.print();}
  if(action==="notifications") {const n=products.filter(p=>p.stock<=p.min).length, e=expenses.filter(x=>x.status==="Menunggu").length;toast(`Ada ${e} pengeluaran dan ${n} produk yang perlu perhatian.`);}
}
window.addEventListener("afterprint",()=>document.body.classList.remove("receipt-print"));
document.addEventListener("keydown",event=>{if(event.key==="Escape")closeModal();});
document.addEventListener("click",event=>{
  const pageButton=event.target.closest("[data-page]");
  if(pageButton){activePage=pageButton.dataset.page;render();return;}
  const actionButton=event.target.closest("[data-action]");
  if(actionButton){handleAction(actionButton.dataset.action,actionButton);return;}
  if(event.target.id==="modal-backdrop")closeModal();
});
document.addEventListener("change",event=>{
  const t=event.target; if(!t.dataset)return;
  if(t.dataset.expfilter){expenseFilter[t.dataset.expfilter]=t.value;render();}
  else if("retfilter" in t.dataset){returnFilter=t.value;render();}
});
document.addEventListener("submit",event=>{
  event.preventDefault();
  const id=event.target.id;
  if(id==="product-form"){
    const fd=new FormData(event.target);
    const date=String(fd.get("expiry-date")||"");
    const initialBatch=String(fd.get("initial-batch-id")||"").trim();
    const p={id:`PR-${String(products.length+1).padStart(3,"0")}`,name:(fd.get("product-name-input")||"").trim(),category:String(fd.get("category")||"").trim(),unit:String(fd.get("product-unit")||"").trim(),buy:Number(fd.get("buy-price")),price:Number(fd.get("sell-price")),stock:Math.floor(Number(fd.get("initial-stock"))),min:Math.floor(Number(fd.get("min-stock"))),status:fd.get("status"),icon:"🧁"};
    if(!p.name||!p.category||!p.unit||!(p.price>0)){toast("Nama, kategori, satuan, dan harga jual wajib diisi.");return;}
    if(!(p.buy>=0)||!(p.stock>=0)||!(p.min>=0)){toast("Harga beli, stok awal, dan stok minimum tidak boleh negatif.");return;}
    if(products.some(x=>x.name.toLowerCase()===p.name.toLowerCase())){toast("Produk dengan nama tersebut sudah terdaftar.");return;}
    if(p.stock>0&&(!initialBatch||!date)){toast("Stok awal harus memiliki nomor batch dan tanggal kedaluwarsa.");return;}
    if(initialBatch&&batches.some(batch=>batch.id.toLowerCase()===initialBatch.toLowerCase())){toast("Nomor batch sudah digunakan.");return;}
    products.unshift(p);
    if(p.stock>0){
      batches.unshift({id:initialBatch,productId:p.id,product:p.name,expiry:date,stock:p.stock});
      const history=logStock(p.name,"Stok masuk","",p.stock,p.stock,`BATCH-${initialBatch}`);
      history.batchId=initialBatch;history.before=0;history.after=p.stock;
    }
    closeModal();render();toast("Produk berhasil disimpan dan siap dikelola.");
  } else if(id==="payment-form"){
    syncCart();
    const paid=Number(document.getElementById("amount-paid").value);const total=cartTotal();
    if(!total){closeModal();render();toast("Keranjang kosong atau stok berubah. Silakan pilih produk kembali.");return;}
    if(!(paid>=total)){toast("Nominal pembayaran belum mencukupi.");return;}
    const method=document.getElementById("payment-method").value;
    const no="TRX-"+String(nextTrx++).padStart(4,"0"), time=clock(), date=todayISO(), cashier=staff();
    const items=Object.entries(cart);
    const details=items.map(([name,v])=>{const product=products.find(p=>p.name===name);return {productId:product.id,product:name,quantity:v.qty,unitPrice:v.price,subtotal:v.qty*v.price};});
    items.forEach(([name,v])=>{
      const deductions=takeFromBatches(name,v.qty);
      const history=logStock(name,"Penjualan","info",-v.qty,productStock(name),no);
      history.batchIds=deductions;
    });
    const change=paid-total;
    salesLog.unshift({no,date,time,by:cashier,cashierId:staffId(),details,total,method,paid,change,status:"Lunas"});salesToday+=total;txToday++;
    recentActs.unshift(`<div class="activity"><i class="activity-dot"></i><div class="activity-copy"><b>Penjualan #${no}</b> berhasil dibayar ${rupiah(total)}<small>${time} · Kasir ${esc(cashier)}</small></div></div>`);
    const receipt=`<div class="receipt"><div class="receipt-head"><h3>Toko Bahan Kue Lotus</h3><p>Jl. Demang Lebar Daun, Palembang<br>Telp. (0711) 123456</p></div><div class="receipt-rule"></div><div class="receipt-meta">No. Transaksi: ${no}<br>Tanggal: ${fmtDate(date)}, ${time}<br>Kasir: ${esc(cashier)}</div><div class="receipt-rule"></div>${details.map(item=>`<div class="receipt-total"><span>${esc(item.product)}<br>${item.quantity} × ${rupiah(item.unitPrice)}</span><b>${rupiah(item.subtotal)}</b></div>`).join("")}<div class="receipt-total grand"><span>Total</span><span>${rupiah(total)}</span></div><div class="receipt-total"><span>Bayar (${esc(method)})</span><span>${rupiah(paid)}</span></div><div class="receipt-total"><span>Kembalian</span><span>${rupiah(change)}</span></div><div class="receipt-rule"></div><div class="receipt-head"><p>Terima kasih telah berbelanja 🙏<br>Semoga harimu manis!</p></div></div><div class="form-actions"><button class="btn btn-light" data-action="close-modal">Tutup</button><button class="btn btn-primary" data-action="print-receipt">▣ Cetak Struk</button></div>`;
    cart={};render();openModal("Pembayaran berhasil · LUNAS","Stok telah diperbarui dan transaksi tersimpan.",receipt);toast("Transaksi berhasil dibayar. Struk siap dicetak.");
  } else if(id==="expense-form"){
    const amount=Number(document.getElementById("expense-amount").value);
    const note=document.getElementById("expense-note").value.trim();
    if(!(amount>0)){toast("Nominal pengeluaran harus lebih besar dari Rp 0.");return;}
    if(!note){toast("Rincian pengeluaran wajib diisi.");return;}
    const file=document.getElementById("expense-file").files[0];
    if(file&&file.size>5*1024*1024){toast("Ukuran lampiran melebihi 5 MB.");return;}
    const owner=role==="owner";
    const user=staff();
    expenses.unshift({id:nextExpenseId++,date:todayISO(),title:note.length>60?note.slice(0,57)+"…":note,note,category:document.getElementById("expense-category").value,by:user,createdBy:user,createdById:staffId(),amount,status:owner?"Disetujui":"Menunggu",approvedBy:owner?user:"",approvedById:owner?staffId():"",approvedAt:owner?todayISO():"",rejectionReason:"",file:file?file.name:""});
    expenseFilter={...expenseFilter,status:"all",category:"all"};
    closeModal();render();toast(owner?`Pengeluaran dicatat dan disetujui oleh ${user}.`:"Pengajuan pengeluaran berhasil dicatat · Menunggu persetujuan pemilik.");
  } else if(id==="adjust-form"){
    const p=products.find(x=>x.name===document.getElementById("adjust-product").value);
    const batchId=document.getElementById("adjust-batch").value;
    const val=document.getElementById("new-stock").value;
    const next=Math.floor(Number(val));
    const reason=document.getElementById("adjust-reason").value.trim();
    if(!p||val===""||!(next>=0)||!reason){toast("Saldo baru dan alasan penyesuaian wajib diisi dengan benar.");return;}
    let batch=batches.find(item=>item.id===batchId);
    if(batchId==="__new"){
      const newId=document.getElementById("adjust-batch-id").value.trim();
      const expiry=document.getElementById("adjust-expiry").value;
      if(!(next>0)||!newId||!expiry){toast("Batch baru memerlukan stok masuk, nomor batch, dan tanggal kedaluwarsa.");return;}
      if(batches.some(item=>item.id.toLowerCase()===newId.toLowerCase())){toast("Nomor batch sudah digunakan.");return;}
      batch={id:newId,productId:p.id,product:p.name,expiry,stock:0};batches.unshift(batch);
    } else if(!batch||batch.product!==p.name){toast("Batch tidak sesuai dengan produk yang dipilih.");return;}
    const before=batch.stock, delta=next-before;
    if(delta===0){toast("Saldo baru sama dengan saldo batch saat ini.");return;}
    if(delta<0&&next<0){toast("Saldo batch tidak boleh negatif.");return;}
    batch.stock=next;syncProductStock(p.name);
    const reference=`ADJ-${todayISO().replace(/-/g,"")}-${String(stockLog.length+1).padStart(3,"0")}`;
    const history=logStock(p.name,delta>0?"Stok masuk":"Penyesuaian","neutral",delta,p.stock,reference);
    history.batchId=batch.id;history.reason=reason;history.before=before;history.after=next;
    closeModal();render();toast(`Batch ${batch.id} disesuaikan dari ${before} menjadi ${next} unit.`);
  } else if(id==="price-form"){
    const p=products.find(x=>x.name===document.getElementById("price-product-select").value);const price=Number(document.getElementById("new-price").value);
    if(!price||price<=0){toast("Harga jual harus lebih besar dari Rp 0.");return;}
    p.price=price;closeModal();render();toast(`Harga jual ${p.name} berhasil diperbarui.`);
  } else if(id==="repack-form"){
    const source=products.find(x=>x.name===document.getElementById("repack-product").value);
    const sourceBatch=batches.find(x=>x.id===document.getElementById("repack-batch").value);
    const output=products.find(x=>x.name===document.getElementById("repack-result-product").value);
    const used=Math.floor(Number(document.getElementById("source-qty").value));
    const produced=Math.floor(Number(document.getElementById("pack-output").value));
    if(!source||!output||source===output||!sourceBatch||sourceBatch.product!==source.name||!(used>0)||used>sourceBatch.stock||!(produced>0)){
      toast("Pilih produk asal dan hasil yang berbeda, batch tersedia, serta jumlah repack yang valid.");return;
    }
    let repackId=`RP-${todayISO().replace(/-/g,"")}-${String(repackTransactions.length+1).padStart(3,"0")}`;
    while(repackTransactions.some(item=>item.id===repackId))repackId+="-1";
    let outputBatchId=repackId;
    while(batches.some(item=>item.id===outputBatchId))outputBatchId+="-1";
    sourceBatch.stock-=used;
    batches.unshift({id:outputBatchId,productId:output.id,product:output.name,expiry:sourceBatch.expiry,stock:produced});
    syncProductStock(source.name);syncProductStock(output.name);
    const transaction={id:repackId,date:todayISO(),time:clock(),sourceProductId:source.id,sourceProduct:source.name,sourceBatch:sourceBatch.id,usedQty:used,resultProductId:output.id,resultProduct:output.name,resultBatch:outputBatchId,producedQty:produced,by:staff(),byId:staffId()};
    repackTransactions.unshift(transaction);
    const sourceHistory=logStock(source.name,"Repack","",-used,source.stock,repackId);
    sourceHistory.batchId=sourceBatch.id;sourceHistory.before=sourceBatch.stock+used;sourceHistory.after=sourceBatch.stock;
    const outputHistory=logStock(output.name,"Hasil repack","",produced,output.stock,repackId);
    outputHistory.batchId=outputBatchId;outputHistory.before=0;outputHistory.after=produced;
    closeModal();render();toast(`Repack ${repackId} tercatat: ${source.name} → ${output.name}.`);
  } else if(id==="return-form"){
    const p=products.find(x=>x.name===document.getElementById("return-product").value);
    const batch=batches.find(x=>x.id===document.getElementById("return-batch").value);
    const qty=Math.floor(Number(document.getElementById("return-qty").value));
    const reason=document.getElementById("return-reason").value.trim();
    const reserved=returns.filter(item=>item.batchId===document.getElementById("return-batch").value&&item.status==="Menunggu").reduce((sum,item)=>sum+item.qty,0);
    if(!p||!batch||batch.product!==p.name||!(qty>0)||qty>batch.stock-reserved){toast("Jumlah retur harus tersedia pada batch yang dipilih (dikurangi pengajuan yang masih menunggu).");return;}
    if(!reason){toast("Alasan retur wajib diisi.");return;}
    const date=todayISO();
    returns.unshift({date:fmtDate(date),dateISO:date,productId:p.id,name:p.name,short:p.name,batchId:batch.id,qty,reason,status:"Menunggu",by:staff(),userId:staffId(),buy:p.buy,approvedBy:"",approvedById:"",reference:`RET-${String(returns.length+1).padStart(4,"0")}`});
    closeModal();render();toast("Pengajuan retur tersimpan dan menunggu keputusan pemilik. Stok belum berubah.");
  } else if(id==="reject-expense-form"){
    const e=expenses.find(item=>item.id===Number(document.getElementById("reject-expense-id").value));
    const reason=document.getElementById("rejection-reason").value.trim();
    if(!e||e.status!=="Menunggu"||!reason){toast("Pengeluaran masih harus menunggu dan alasan penolakan wajib diisi.");return;}
    e.status="Ditolak";e.approvedBy=staff();e.approvedById=staffId();e.approvedAt=todayISO();e.rejectionReason=reason;
    closeModal();render();toast(`Pengajuan ditolak oleh ${e.approvedBy}. Alasan penolakan tersimpan.`);
  } else {
    closeModal();
  }
});
let authenticatedUser=null;
document.getElementById("active-role").addEventListener("change",event=>{
  if(authenticatedUser&&authenticatedUser.role==="cashier"&&event.target.value==="owner"){
    event.target.value="cashier";
    toast("Kasir tidak memiliki akses mode Pemilik Toko.");
    return;
  }
  role=event.target.value;
  if(role==="cashier"&&["reports","returns"].includes(activePage))activePage="dashboard";
  render();toast(role==="owner"?"Mode Pemilik Toko aktif · Akses penuh.":"Mode Kasir aktif · Fokus transaksi, cek stok, dan pengajuan.");
});
document.getElementById("mobile-menu").addEventListener("click",()=>document.getElementById("sidebar").classList.toggle("open"));
document.getElementById("notification-button").addEventListener("click",()=>handleAction("notifications",{dataset:{}}));
document.getElementById("global-search").addEventListener("keydown",event=>{if(event.key==="Enter"){activePage=role==="owner"?"products":"inventory";render();const field=document.getElementById(role==="owner"?"product-search":"stock-search");field.value=event.target.value;field.dispatchEvent(new Event("input"));}});

async function showAuthenticatedApp(user) {
  authenticatedUser=user;
  role=user.role;
  document.querySelector(".user-mini strong").textContent=user.name;
  document.querySelector(".user-mini .avatar").textContent=user.initials;
  document.getElementById("active-role").value=role;
  document.getElementById("login-page").hidden=true;
  document.getElementById("app-shell").hidden=false;
  render();
}

async function checkSession() {
  try {
    const response=await fetch("/api/session",{headers:{Accept:"application/json"}});
    if(response.ok){
      showAuthenticatedApp(await response.json());
      return;
    }
  } catch {}
  document.getElementById("login-page").hidden=false;
  document.getElementById("app-shell").hidden=true;
}

document.getElementById("login-form").addEventListener("submit",async event=>{
  event.preventDefault();
  const form=new FormData(event.target);
  const submit=event.target.querySelector("button[type='submit']");
  const error=document.getElementById("login-error");
  submit.disabled=true;
  error.hidden=true;
  try {
    const response=await fetch("/api/login",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({username:form.get("username"),password:form.get("password")})});
    const result=await response.json();
    if(!response.ok){error.textContent=result.message||"Login gagal.";error.hidden=false;return;}
    showAuthenticatedApp(result.user);
  } catch {
    error.textContent="Tidak dapat terhubung ke server. Coba lagi.";
    error.hidden=false;
  } finally {
    submit.disabled=false;
  }
});
document.getElementById("toggle-password").addEventListener("click",event=>{
  const field=document.getElementById("login-password");
  const show=field.type==="password";
  field.type=show?"text":"password";
  event.target.textContent=show?"Sembunyikan":"Lihat";
});
document.getElementById("logout-button").addEventListener("click",async ()=>{
  await fetch("/api/logout",{method:"POST"}).catch(()=>{});
  document.getElementById("login-form").reset();
  document.getElementById("login-page").hidden=false;
  document.getElementById("app-shell").hidden=true;
  activePage="dashboard";
});
checkSession();
