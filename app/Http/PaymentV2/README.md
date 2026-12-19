# Dokumentasi Payment V2 (`app/Http/PaymentV2`)

Panduan ringkas untuk memahami alur, daftar tabel database yang terlibat, serta cara melacak masalah (*troubleshooting*) pada modul **Payment V2**.  
Kode lama (*legacy*) tetap dibiarkan utuh sehingga jika sewaktu-waktu perlu *rollback*, cukup tukar pointer route di `routes/api.php`.

---

## 1. Struktur Folder & Peran Masing-Masing File

```text
app/Http/PaymentV2/
├── Arrears/                  # Urusan denda keterlambatan (tabel: arrears)
│   ├── M_ArrearsV2.php
│   ├── R_ArrearsV2.php       # Query ambil & kunci status PENDING denda
│   ├── S_ArrearsV2.php       # Pembayaran denda FIFO, restore saat reject
│   └── C_ArrearsV2.php
│
├── BungaMenurun/             # Pembayaran pokok sebagian / bunga menurun
│   ├── R_BungaMenurunV2.php  # Ambil rate bunga (credit.INTEREST_RATE -> fallback R_MsRateRanges)
│   ├── S_BungaMenurunV2.php  # Hitung alokasi denda->bunga->pokok, recalc bunga, eksekusi & cancel
│   └── C_BungaMenurunV2.php  # Endpoint: POST payment_bunga_menurun
│
├── CreditLedger/             # Update saldo & status kontrak kredit (tabel: credit, cr_blacklist)
│   ├── M_CreditV2.php
│   └── S_CreditLedgerV2.php  # Status global AC/PT/BL/CL, blacklist otomatis, bulkUpdateSchedules()
│
├── Kwitansi/                 # Urusan kwitansi, detail kwitansi, list, & blokir transaksi pending
│   ├── M_KwitansiV2.php
│   ├── R_KwitansiV2.php      # Query GET payment, pending list, & payment_cancel_list
│   ├── S_KwitansiV2.php      # Simpan kwitansi/detail & ensureNoPendingTransaction()
│   ├── Rs_KwitansiV2.php     # Format JSON response kwitansi
│   ├── Rs_KwitansiPendingPayment.php
│   └── C_KwitansiV2.php
│
├── Payment/                  # Pintu utama angsuran reguler, approval, & cancel
│   ├── M_PaymentV2.php
│   ├── R_PaymentV2.php
│   ├── S_PaymentV2.php       # storeAngsuran(), approve() (PENDING & WAITING CANCEL), cancel()
│   └── C_PaymentV2.php       # Endpoint: GET/POST payment, payment_approval, payment_cancel, payment_cancel_list
│
├── Pelunasan/                # Cek tagihan pelunasan & proses pelunasan (flat & bunga_menurun)
│   ├── R_PelunasanV2.php     # Hitung sisa pokok, tunggakan bunga, denda, pinalti
│   ├── S_PelunasanV2.php     # Simpan pelunasan PENDING, execute(), cancel()
│   └── C_PelunasanV2.php     # Endpoint: POST pelunasan, POST payment_pelunasan
│
└── StateLog/                 # Snapshot sebelum transaksi agar cancel cepat & akurat
    ├── M_PaymentStateLogV2.php
    └── S_PaymentStateLogV2.php # capture() 1 row JSON & restore() saat cancel
```

> Konstanta status kredit global (`AC`, `PT`, `BL`, `CL`, `A`, `D`) ada di `app/Enums/CreditStatus.php`.

---

## 2. Daftar Database & Tabel yang Terkait

| Nama Tabel | Fungsi Utama di Payment V2 | Kapan Berubah? |
|---|---|---|
| **`credit`** | Menyimpan kontrak pinjaman, total terbayar (`PAID_PRINCIPAL`, `PAID_INTEREST`, `PAID_PENALTY`), diskon, rate (`INTEREST_RATE`), serta status (`STATUS`: `A`/`D`, `STATUS_REC`: `AC`/`PT`/`BL`/`CL`). | Saat transaksi berstatus `PAID` (langsung cash kasir atau setelah `approval`), dan saat `cancel` (dikembalikan ke state awal). |
| **`credit_schedule`** | Jadwal angsuran per periode (`PRINCIPAL`, `INTEREST`, `PAYMENT_VALUE_*`, `PAID_FLAG`: `''` / `'PENDING'` / `'PAID'`). | Jadi `PENDING` saat menunggu approval, jadi `PAID` saat dieksekusi (via `bulkUpdateSchedules`), atau kembali seperti semula saat `reject`/`cancel`. |
| **`arrears`** | Catatan denda keterlambatan (`PAST_DUE_PENALTY`, `PAID_PENALTY`, `WOFF_PENALTY`, `STATUS_REC`: `A`/`PENDING`/`S`/`D`). | Jadi `PENDING` saat menunggu approval, jadi `S` (lunas normal) atau `D` (lunas dengan diskon) saat dibayar, atau kembali `A` saat `reject`/`cancel`. |
| **`kwitansi`** | Header transaksi pembayaran (`NO_TRANSAKSI`, `PAYMENT_TYPE`: `angsuran`/`pelunasan`/`pokok_sebagian`, `STTS_PAYMENT`: `PENDING`/`PAID`/`REJECTED`/`WAITING CANCEL`/`CANCEL`). | Dibuat saat create payment/pelunasan/bunga_menurun; status berubah saat `approval` atau `cancel`. |
| **`kwitansi_structur_detail`** | Rincian baris angsuran khusus `PAYMENT_TYPE = 'angsuran'`. | Di-insert saat `POST payment`. |
| **`kwitansi_detail_pelunasan`** | Rincian baris angsuran khusus `PAYMENT_TYPE = 'pelunasan'` dan `'pokok_sebagian'`. | Di-insert saat `POST payment_pelunasan` atau `POST payment_bunga_menurun`. |
| **`payment`** | Buku besar histori pembayaran per item/angsuran (`INVOICE`, `LOAN_NUM`, `STTS_RCRD`: `PAID`/`CANCEL`, `ORIGINAL_AMOUNT`). | Di-insert saat eksekusi `PAID`; status diubah ke `CANCEL` saat pembatalan disetujui. |
| **`payment_detail`** | Rincian komponen tiap baris `payment` (`ACC_KEYS`: `ANGSURAN_POKOK`, `ANGSURAN_BUNGA`, `BAYAR_DENDA`, `DISKON_*`, dll.). | Di-insert bersamaan dengan `payment`. |
| **`cr_blacklist`** | Daftar kontrak/nasabah yang masuk blacklist otomatis ketika pelunasan memakai **diskon pokok** (`DISKON_POKOK > 0` → `STATUS_REC = 'BL'`). | Di-insert saat status kredit resolved menjadi `BL`. |
| **`payment_state_logs`** | Snapshot 1 baris JSON (`before_state`) yang merekam kondisi `credit`, `credit_schedule`, dan `arrears` tepat sebelum transaksi. | Di-insert saat create (`capture`), lalu di-restore saat `cancel` (`status`: `APPLIED` → `REVERTED`). |
| **`kwitansi_sequences`** | Counter nomor transaksi (`NO_TRANSAKSI`) per cabang agar generate kode instan `O(1)` tanpa scan tabel `kwitansi`. | Di-increment setiap kali `generateCodeKwitansi()` dipanggil. |
| **`tasks` / log tugas** | Antrean tugas approval & notifikasi (`TasksRepository`). | Di-insert saat butuh approval (`PENDING` / `WAITING CANCEL`) dan saat disetujui/ditolak. |

*(Catatan: untuk invoice lama yang dibuat sebelum `payment_state_logs` ada, proses cancel tetap punya fallback ke tabel legacy `credit_before`, `credit_schedule_before`, dan `arrears_before`.)*

---

## 3. Ringkasan Alur Proses

### A. Create Pembayaran (`payment`, `payment_pelunasan`, `payment_bunga_menurun`)
1. **Cek Pending (`ensureNoPendingTransaction`):** Sistem menolak transaksi baru jika `kwitansi` untuk `LOAN_NUMBER` tersebut masih punya status `PENDING` atau `WAITING CANCEL`.
2. **Generate Nomor Invoice:** Memakai `generateCodeKwitansi()` (counter dari `kwitansi_sequences`).
3. **Simpan Kwitansi & Detail:** Simpan ke `kwitansi` + `kwitansi_structur_detail` atau `kwitansi_detail_pelunasan`.
4. **Simpan Snapshot:** Simpan 1 baris kondisi sebelum transaksi ke `payment_state_logs`.
5. **Tentukan Status Awal:**
   - **Cash non-kolektor & tanpa diskon** (pada `angsuran` / `bunga_menurun`): langsung `PAID` → update `credit_schedule`, `arrears`, `credit`, dan insert `payment` + `payment_detail`.
   - **Transfer / Kolektor (`mcf`, `kolektor`) / Diskon / Pelunasan:** status `PENDING` → tandai jadwal & denda terkait menjadi `PENDING`, lalu tunggu approval HO/Admin.

### B. Approval (`POST payment_approval`)
- Menerima `STTS_PAYMENT` **`PENDING`** maupun **`WAITING CANCEL`**:
  - Jika **`PENDING`** + `flag = 'yes'` → jalankan eksekusi (`execute`) sesuai `PAYMENT_TYPE`, ubah `kwitansi` jadi `PAID`.
  - Jika **`PENDING`** + `flag = 'no'` →
    - Jika posisi `admin`: ubah `kwitansi` ke `WAITING CANCEL` untuk persetujuan HO.
    - Selain itu: kembalikan jadwal `PENDING` ke `''`, kembalikan `arrears` `PENDING` ke `'A'` (denda hanya dihitung ulang jika jadwal **belum** `PAID`), ubah `kwitansi` jadi `REJECTED`.
  - Jika **`WAITING CANCEL`** + `flag = 'yes'` → jalankan pembatalan/restore state.
  - Jika **`WAITING CANCEL`** + `flag = 'no'` → batalkan pengajuan cancel, `kwitansi` kembali `PAID`.

### C. Cancel (`POST payment_cancel` / Approve `WAITING CANCEL`)
1. Ubah `kwitansi.STTS_PAYMENT = 'CANCEL'` dan `payment.STTS_RCRD = 'CANCEL'`.
2. Panggil `S_PaymentStateLogV2::restore()` → langsung mengembalikan `credit`, `credit_schedule`, dan `arrears` persis seperti kondisi sebelum transaksi tersebut dari `payment_state_logs`.

---

## 4. Panduan Cepat Troubleshooting ("Kalau Ada Masalah, Cek Di Mana?")

| Gejala / Masalah | Kemungkinan Penyebab | File & Tabel yang Dicek |
|---|---|---|
| **Tidak bisa bayar / `pelunasan` & `struktur_kredit` mengembalikan `[]`** | Masih ada transaksi `PENDING` atau `WAITING CANCEL` untuk kontrak tersebut. | Cek tabel `kwitansi` (`LOAN_NUMBER`, `STTS_PAYMENT`); approve/reject dulu lewat `payment_approval`. |
| **Kontrak sudah lunas semua angsurannya tapi `STATUS` masih `'A'` (belum close)** | Ada baris `arrears` dengan `STATUS_REC = 'A'` yang lupa tertutup atau sisa `PAST_DUE_PENALTY > 0`. | Cek `arrears` untuk `LOAN_NUMBER` tersebut, dan cek `S_CreditLedgerV2::refreshInstallmentStatus()`. |
| **Bunga jadwal ke depan meleset setelah bayar pokok sebagian** | `credit.INTEREST_RATE` masih `0` sehingga jatuh ke fallback `R_MsRateRanges` / `EFF_RATE`. | Cek kolom `credit.INTEREST_RATE` dan `R_BungaMenurunV2::resolveRate()`. |
| **Denda ikut terhitung ulang saat reject padahal angsuran sudah `PAID`** | Cek logika pengecekan `PAID_FLAG` sebelum `calculateArrears()`. | Cek `S_ArrearsV2::restorePendingOnReject()`. |
| **Error nomor invoice kembar atau lambat saat create** | Tabel `kwitansi_sequences` belum ter-migrate atau belum tersinkron dengan nomor terakhir di `kwitansi`. | Pastikan sudah `php artisan migrate`; cek row cabang terkait di `kwitansi_sequences` dan `app/Helpers/Helper.php`. |
| **Cancel tidak mengembalikan jadwal/denda dengan benar** | Invoice lama (dibuat sebelum `payment_state_logs` ada) masuk ke jalur fallback, atau `payment_state_logs.status` sudah `REVERTED`. | Cek tabel `payment_state_logs` (`no_invoice`, `status`) dan `S_PaymentStateLogV2::restore()`. |

---

## 5. Cara Rollback Cepat Jika Darurat

Semua controller dan service lama tetap ada (hanya di-comment di `routes/api.php`). Jika terjadi kendala mendesak pada salah satu endpoint V2, buka `routes/api.php`, comment baris V2 yang bermasalah, lalu uncomment baris legacy pasangannya (`PaymentController`, `PelunasanController`, `C_PokokSebagian`).
