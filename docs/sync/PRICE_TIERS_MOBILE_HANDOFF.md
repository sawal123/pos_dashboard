# Handoff POS Mobile: Fitur Tingkatan Harga (Price Tiers / Sales Channels)

Dokumen ini menjadi panduan integrasi resmi antara **POS Dashboard (Backend / Sync API)** dan **POS Mobile** untuk fitur **Tingkatan Harga** (contoh: **Outlet** sebagai master, **GrabFood**, **GoFood**, **ShopeeFood**, **Grosir**, dll.).

---

## 1. Aturan Bisnis Utama

1. **Outlet adalah Harga Master**
   - Transaksi **Outlet** direpresentasikan dengan `price_tier_sync_id = null` (dan `price_tier_name = null`).
   - Harga jual master + harga promo (`promo_price`) **hanya berlaku pada transaksi Outlet**.
2. **Tingkatan Harga Non-Outlet (GrabFood, GoFood, dll.)**
   - Dikelola per bisnis (`business_id`).
   - **`promo_price` produk diabaikan** pada tier non-Outlet.
   - Urutan penentuan harga produk pada tier non-Outlet:
     1. **Override manual produk** (`is_override = true` / baris di `product_price_tiers`) → pakai harga manual tersebut.
     2. **Markup otomatis** jika tidak ada override manual → hitung dari **harga dasar cabang** (`product.price`, yang sudah di-resolve sesuai cabang perangkat saat pull) + rumus markup tier:
        - `markup_type = "percent"`: `round(basePrice * (1 + markup_value / 100))`
        - `markup_type = "fixed"`: `round(basePrice + markup_value)`
        - `markup_type = "none"`: `basePrice`
        - Jika `rounding_unit > 0` (`100`, `500`, atau `1000`): `round(hasil / rounding_unit) * rounding_unit`
        - Hasil akhir selalu `max(0, hasil)`.
   - *Catatan:* `markup_value` boleh bernilai negatif (misal `-10` untuk diskon Grosir/Reseller).
3. **Varian Produk (`VariantOption`)**
   - Tambahan harga varian (`price_adjustment`) tetap dijumlahkan seperti biasa di atas harga tier produk:
     `unit_price = resolvedTierPrice + sum(variant.price_adjustment)`.

---

## 2. Kontrak API `GET /api/sync/pull`

Endpoint: `GET /api/sync/pull?business_id={id}&device_identifier={identifier}&after={cursor}&limit={limit}`

### 2.1 Entity Baru: `price_tiers`
Setiap perubahan pada tingkatan harga akan dikirim dalam `data.records` dengan `entity: "price_tiers"`:

```json
{
  "entity": "price_tiers",
  "sync_sequence": 142,
  "data": {
    "sync_id": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
    "sync_version": 1,
    "name": "GrabFood",
    "code": "grabfood",
    "markup_type": "percent",
    "markup_value": 20,
    "rounding_unit": 500,
    "is_active": true,
    "sort_order": 1,
    "status": "active"
  }
}
```

- Jika `status === "deleted"` atau `is_active === false`, sembunyikan tier tersebut dari pemilih channel di layar kasir.
- Gunakan `sync_id` sebagai primary key sinkronisasi di database lokal mobile.

### 2.2 Field Tambahan pada Entity `products`: `tier_prices`
Setiap record `products` kini menyertakan array `tier_prices` yang sudah dihitung server berdasarkan **harga cabang perangkat** dan override manual produk:

```json
{
  "entity": "products",
  "sync_sequence": 145,
  "data": {
    "sync_id": "4c2f9c2a-8b9f-4e1a-9a3f-1b7d2c3e4f5a",
    "sync_version": 3,
    "name": "Es Kopi Susu",
    "sku": "EKS-001",
    "price": 20000,
    "promo_price": 17000,
    "status": "active",
    "variant_group_sync_ids": [],
    "tier_prices": [
      {
        "price_tier_sync_id": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
        "price": 26000,
        "is_override": true
      },
      {
        "price_tier_sync_id": "7e9a1c3d-5f2b-4a8c-8d1e-0a2b3c4d5e6f",
        "price": 24000,
        "is_override": false
      }
    ]
  }
}
```

**Rekomendasi offline fallback di Mobile:**
- Saat kasir memilih sebuah `price_tier`:
  1. Cari entri pada `product.tier_prices` yang cocok dengan `price_tier_sync_id`. Jika ada → gunakan `price` tersebut.
  2. Jika produk belum memiliki entri di `tier_prices` (misal tier baru ditambahkan sebelum produk di-pull ulang) → hitung langsung di client menggunakan `calculateMarkupPrice(product.price, tier)` sesuai rumus di Bagian 1.

### 2.3 Field Tambahan pada Entity `sales`
Setiap record `sales` yang di-pull kini menyertakan:

```json
{
  "entity": "sales",
  "sync_sequence": 150,
  "data": {
    "sync_id": "a1b2c3d4-...",
    "price_tier_sync_id": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
    "price_tier_name": "GrabFood",
    "transaction_number": "TRX-20270101-0001",
    "subtotal": 52000,
    "total_amount": 52000
  }
}
```
*(Untuk transaksi Outlet, keduanya bernilai `null`.)*

---

## 3. Kontrak API `POST /api/sync/push`

Endpoint: `POST /api/sync/push`

### 3.1 Push Transaksi (`sales` + `sale_items`) — Semua Role (`full` & `cashier_safe`)
Kasir maupun Owner dapat mendorong transaksi dengan channel tertentu:

```json
{
  "business_id": 1,
  "device_identifier": "POS-ANDROID-01",
  "request_id": "f47ac10b-58cc-4372-a567-0e02b2c3d479",
  "changes": {
    "sales": [
      {
        "sync_id": "11111111-2222-4333-8444-555555555555",
        "shift_sync_id": "66666666-7777-4888-8999-aaaaaaaaaaaa",
        "price_tier_sync_id": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
        "price_tier_name": "GrabFood",
        "transaction_number": "TRX-MOB-001",
        "status": "completed",
        "subtotal": 52000,
        "discount_amount": 0,
        "tax_amount": 0,
        "total_amount": 52000,
        "payment_method": "qris",
        "payment_status": "paid",
        "sold_at": "2027-01-01 08:00:00"
      }
    ],
    "sale_items": [
      {
        "sync_id": "bbbbbbbb-cccc-4ddd-8eee-ffffffffffff",
        "sale_sync_id": "11111111-2222-4333-8444-555555555555",
        "product_sync_id": "4c2f9c2a-8b9f-4e1a-9a3f-1b7d2c3e4f5a",
        "product_name": "Es Kopi Susu",
        "product_sku": "EKS-001",
        "unit_price": 26000,
        "quantity": 2,
        "line_total": 52000
      }
    ]
  }
}
```

- **Penting:** Pastikan aritmetika konsisten (`unit_price * quantity = line_total`, `sum(line_total) = subtotal`, `subtotal - discount_amount + tax_amount = total_amount`) karena `SyncAuthorizationPolicy` memvalidasi konsistensi finansial untuk semua role.
- Jika transaksi adalah transaksi **Outlet**, kirim `price_tier_sync_id: null` (atau tidak perlu disertakan).

### 3.2 Push Master `price_tiers` & Override Produk — Khusus Role `full` (Owner/Member)
- **Role `cashier_safe`:** Push `changes.price_tiers` dan `changes.deletions` (`entity: "price_tiers"`) **ditolak dengan HTTP `403`** (`SYNC_OPERATION_NOT_ALLOWED`). Jangan tampilkan menu CRUD tingkatan harga untuk role kasir.
- **Role `full` (Owner/Member):**
  - Upsert tier via `changes.price_tiers`:
    ```json
    "price_tiers": [
      {
        "sync_id": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
        "base_sync_version": null,
        "name": "GrabFood",
        "code": "grabfood",
        "markup_type": "percent",
        "markup_value": 20,
        "rounding_unit": 500,
        "is_active": true,
        "sort_order": 1,
        "status": "active"
      }
    ]
    ```
  - Hapus (soft-delete) tier via `changes.deletions`:
    ```json
    "deletions": [
      {
        "entity": "price_tiers",
        "sync_id": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
        "base_sync_version": 1
      }
    ]
    ```
  - Opsional: simpan override manual saat push `changes.products`:
    ```json
    "tier_prices": [
      {
        "price_tier_sync_id": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
        "price": 26000
      }
    ]
    ```
    *(Kirim `"price": null` untuk menghapus override manual dan kembali ke rumus markup otomatis.)*

---

## 4. Saran Perubahan Schema Lokal (SQLite) POS Mobile

1. **Tabel baru `price_tiers`:**
   - `sync_id` (TEXT PRIMARY KEY)
   - `sync_version` (INTEGER DEFAULT 1)
   - `name` (TEXT NOT NULL)
   - `code` (TEXT NULL)
   - `markup_type` (TEXT DEFAULT `'none'`) — `none` | `percent` | `fixed`
   - `markup_value` (REAL DEFAULT 0)
   - `rounding_unit` (INTEGER DEFAULT 0) — `0` | `100` | `500` | `1000`
   - `is_active` (INTEGER DEFAULT 1)
   - `sort_order` (INTEGER DEFAULT 0)
   - `status` (TEXT DEFAULT `'active'`)
2. **Tabel baru `product_price_tiers`:**
   - `product_sync_id` (TEXT NOT NULL)
   - `price_tier_sync_id` (TEXT NOT NULL)
   - `price` (INTEGER NOT NULL)
   - `is_override` (INTEGER DEFAULT 0)
   - `PRIMARY KEY (product_sync_id, price_tier_sync_id)`
3. **Kolom tambahan pada tabel `sales` (migration additive):**
   - `price_tier_sync_id` (TEXT NULL)
   - `price_tier_name` (TEXT NULL)

---

## 5. Panduan UI/UX Kasir Mobile & Struk

1. **Pemilih Tingkatan Harga di Layar Kasir:**
   - Tampilkan pill/chip horizontal (**Outlet** sebagai default terpilih, diikuti daftar `price_tiers` yang `status = 'active'` & `is_active = 1` urut `sort_order`).
   - Sembunyikan bar pemilih jika bisnis belum memiliki `price_tiers` aktif agar layar kasir tetap bersih.
2. **Perubahan Channel Saat Keranjang Sudah Terisi:**
   - Saat kasir berpindah channel (misal dari `Outlet` ke `GrabFood`), otomatis hitung ulang `unit_price` seluruh item di keranjang (+ `variant_adjustment`) dan perbarui tampilan harga pada daftar produk.
   - Pastikan badge/harga coret `promo_price` hanya tampil ketika channel yang dipilih adalah **Outlet**.
3. **Riwayat Transaksi & Struk Thermal:**
   - Tampilkan badge nama channel di riwayat transaksi jika `price_tier_name` tidak kosong.
   - Di struk cetak/PDF, cetak baris `Channel: <price_tier_name>` (misal `Channel: GrabFood`) jika transaksi bukan Outlet.

---

## 6. Checklist Verifikasi Integrasi Mobile ↔ Backend

- [ ] Pull awal (`after=0`) menerima entity `price_tiers` dan field `tier_prices` di `products`.
- [ ] Ganti harga produk atau override di Dashboard Web → pull delta menerima versi produk terbaru beserta `tier_prices` terupdate.
- [ ] Checkout di Mobile dengan channel **Outlet** menerapkan `promo_price` (jika ada) dan mengirim `price_tier_sync_id: null`.
- [ ] Checkout di Mobile dengan channel **GrabFood** mengabaikan `promo_price`, menerapkan harga tier, dan mengirim `price_tier_sync_id` + `price_tier_name`.
- [ ] Login sebagai **Kasir** (`cashier_safe`) berhasil push transaksi GrabFood ke `/api/sync/push` (HTTP `200`) dan muncul dengan badge **GrabFood** di Dashboard Transaksi & Laporan Web.
- [ ] Mode **Offline**: kasir tetap dapat berpindah antara Outlet / GrabFood / GoFood, menyelesaikan transaksi, mencetak struk dengan label channel, lalu sinkron otomatis saat online kembali.

---

## 7. Mobile REST API Manajemen Tingkatan Harga (`auth:sanctum` + token `mobile`)

Selain jalur sinkronisasi offline (`/api/sync/pull` & `/api/sync/push`), tersedia endpoint REST langsung untuk layar manajemen **Tingkatan Harga** di POS Mobile:

| Method | Endpoint | Akses | Fungsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/mobile/businesses/{business}/price-tiers` | Semua anggota bisnis | Daftar tingkatan harga aktif (`data`) + template cepat (`presets`) |
| `POST` | `/api/mobile/businesses/{business}/price-tiers` | Owner (`PRODUCTS_MANAGE`) | Tambah tingkatan harga baru (`201 Created`) |
| `PATCH` | `/api/mobile/businesses/{business}/price-tiers/{priceTier}` | Owner (`PRODUCTS_MANAGE`) | Ubah nama, kode, markup (`none`/`percent`/`fixed`), pembulatan, urutan |
| `PATCH` | `/api/mobile/businesses/{business}/price-tiers/{priceTier}/toggle` | Owner (`PRODUCTS_MANAGE`) | Aktifkan / nonaktifkan tingkatan harga |
| `DELETE` | `/api/mobile/businesses/{business}/price-tiers/{priceTier}` | Owner (`PRODUCTS_MANAGE`) | Hapus (soft-delete) tingkatan harga & bersihkan override produknya |
| `PUT` | `/api/mobile/businesses/{business}/products/{product}/tier-prices` | Owner (`PRODUCTS_MANAGE`) | Simpan/hapus override harga manual produk per tingkatan |

### Contoh Body `PUT /api/mobile/businesses/{business}/products/{product}/tier-prices`
```json
{
  "outlet_id": 2,
  "tier_prices": [
    { "price_tier_id": 1, "price": 27500 },
    { "price_tier_id": 2, "price": null }
  ]
}
```
*(Kirim `"price": null` untuk menghapus override manual dan kembali ke rumus markup otomatis. Format map `{ "1": 27500, "2": null }` juga didukung.)*
