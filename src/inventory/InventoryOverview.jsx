import React, { useMemo, useState } from "react";
import "./inventory.css";

const locations = [
  { id: "all", name: "Semua lokasi" },
  { id: "warehouse", name: "Gudang Pusat" },
  { id: "outlet-01", name: "Yardek Outlet 01" },
  { id: "outlet-02", name: "Yardek Outlet 02" },
  { id: "outlet-03", name: "Yardek Outlet 03" }
];

const demoStock = [
  { item: "House Blend Beans", sku: "ING-001", unit: "kg", warehouse: 42, outlet01: 4.5, outlet02: 3.2, outlet03: 5.0, reorder: 10 },
  { item: "Fresh Milk", sku: "ING-002", unit: "L", warehouse: 80, outlet01: 8, outlet02: 6, outlet03: 9, reorder: 20 },
  { item: "Vanilla Syrup", sku: "ING-003", unit: "btl", warehouse: 24, outlet01: 2, outlet02: 1, outlet03: 3, reorder: 6 },
  { item: "Paper Cup 12 oz", sku: "PKG-001", unit: "pcs", warehouse: 1200, outlet01: 140, outlet02: 95, outlet03: 160, reorder: 300 }
];

const movements = [
  { date: "10 Des 2026 · 09:15", ref: "TRF-00012", item: "House Blend Beans", route: "Gudang Pusat → Outlet 01", qty: "3.000 kg", state: "Dalam perjalanan" },
  { date: "10 Des 2026 · 08:40", ref: "RCV-00031", item: "Fresh Milk", route: "Supplier → Gudang Pusat", qty: "+40.000 L", state: "Diterima" },
  { date: "09 Des 2026 · 17:20", ref: "TRF-00011", item: "Paper Cup 12 oz", route: "Gudang Pusat → Outlet 02", qty: "200 pcs", state: "Diterima" }
];

export default function InventoryOverview() {
  const [location, setLocation] = useState("all");
  const rows = useMemo(() => demoStock.map((row) => ({
    ...row,
    quantity: location === "warehouse" ? row.warehouse :
      location === "outlet-01" ? row.outlet01 :
      location === "outlet-02" ? row.outlet02 :
      location === "outlet-03" ? row.outlet03 :
      row.warehouse + row.outlet01 + row.outlet02 + row.outlet03
  })), [location]);

  return <section className="inventory-panel" id="inventory">
    <div className="inventory-heading">
      <div><p className="eyebrow">SUPPLY CHAIN CONTROL</p><h2>Inventory management</h2><p className="muted">Pantau stok gudang pusat, outlet, dan barang dalam perjalanan.</p></div>
      <span className="demo-pill">DEMO DATA</span>
    </div>
    <div className="inventory-kpis">
      <article><span>Lokasi persediaan</span><strong>5</strong><small>1 gudang · 3 outlet · 1 transit</small></article>
      <article><span>Item bahan baku</span><strong>4</strong><small>Contoh master bahan baku</small></article>
      <article><span>Transfer berjalan</span><strong>1</strong><small>Menunggu konfirmasi outlet</small></article>
      <article><span>Perlu replenishment</span><strong>2</strong><small>Contoh batas minimum stok</small></article>
    </div>
    <div className="inventory-toolbar"><div><h3>Stock by location</h3><p className="muted">Pilih lokasi untuk melihat posisi persediaan.</p></div><select aria-label="Pilih lokasi persediaan" value={location} onChange={(event) => setLocation(event.target.value)}>{locations.map((item) => <option value={item.id} key={item.id}>{item.name}</option>)}</select></div>
    <div className="inventory-table-wrap"><table className="inventory-table"><thead><tr><th>Item bahan baku</th><th>SKU</th><th>Stok tersedia</th><th>Min. stok</th><th>Status</th></tr></thead><tbody>{rows.map((row) => <tr key={row.sku}><td><b>{row.item}</b></td><td>{row.sku}</td><td>{row.quantity.toLocaleString("id-ID")} {row.unit}</td><td>{row.reorder} {row.unit}</td><td><span className={row.quantity < row.reorder ? "stock-warning" : "stock-ok"}>{row.quantity < row.reorder ? "Perlu cek" : "Aman"}</span></td></tr>)}</tbody></table></div>
    <div className="inventory-toolbar movement-heading"><div><h3>Recent stock movements</h3><p className="muted">Riwayat penerimaan dan transfer antar lokasi.</p></div><span className="demo-pill">CONTOH</span></div>
    <div className="movement-list">{movements.map((item) => <article className="movement-row" key={item.ref}><div className="movement-symbol">↔</div><div className="movement-main"><b>{item.item}</b><span>{item.ref} · {item.route}</span></div><div className="movement-meta"><b>{item.qty}</b><span>{item.date}</span></div><span className="movement-state">{item.state}</span></article>)}</div>
    <p className="inventory-note">Angka, lokasi, dan aktivitas pada layar ini adalah data simulasi untuk demonstrasi. Database dan transaksi riil belum dihubungkan.</p>
  </section>;
}
