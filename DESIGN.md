# DESIGN.md: Sistem Rekam Medis Elektronik (RME) RSGM Gusti Hasan Aman

## Design Read
Reading this as: clinical EHR/SIMRS administration and electronic medical record workstation for RSGM Gusti Hasan Aman doctors, nurses, and medical record officers, in a calm high-legibility clinical document style, dial `ENERGY 1 / RHYTHM 2 / MOTION 1`.

## Identity & Character
- **Audience:** Dokter Spesialis (DPJP), Perawat/Paramedis, Petugas Rekam Medis, dan Admin SIMRS yang mengisi dan memverifikasi dokumen klinis sepanjang shift.
- **Voice:** Tegas, langsung, klinis, berbahasa Indonesia baku. Tanpa buzzword, tanpa emoji dekoratif, tanpa karakter em dash.
- **Identity Motif:** Penanda kode dokumen monospasi ringkas (`.rsgm-code-chip`, mis. `RI05B`, `ICU_MASUK`) yang konsisten di seluruh katalog, daftar riwayat, header formulir, dan lembar cetak, dipadukan struktur 2 kolom (rail identitas pasien readonly di kiri, lembar isian klinis di kanan).

## Dials
- **Dial:** `ENERGY 1 / RHYTHM 2 / MOTION 1`
- **ENERGY 1 (Calm):** Permukaan terang dan stabil agar tenaga medis bisa membaca puluhan field klinis tanpa kelelahan mata.
- **RHYTHM 2 (Consistent with deliberate breaks):** Komposisi dibedakan berdasarkan peran: rail identitas pasien yang padat, toolbar filter satu baris, tabel katalog yang dapat dipindai cepat, dan seksi form klinis dengan pemisah tipografis.
- **MOTION 1 (Hover & focus states only):** Transisi mikro `150ms` untuk hover/focus dan pembukaan popover. Tanpa animasi berulang tanpa henti (infinite pulse/bounce) dan mematuhi `@media (prefers-reduced-motion: reduce)`.

## Color Tokens (WCAG AA Verified >= 4.5:1)
```css
:root {
  /* Neutrals */
  --rsgm-canvas: #f8fafc;
  --rsgm-surface: #ffffff;
  --rsgm-surface-subtle: #f1f5f9;
  --rsgm-border: #cbd5e1;
  --rsgm-border-subtle: #e2e8f0;
  --rsgm-text-primary: #0f172a;     /* 17.85:1 on #fff */
  --rsgm-text-secondary: #334155;   /* 12.63:1 on #fff, 9.90:1 on #f8fafc */
  --rsgm-text-muted: #475569;       /* 7.58:1 on #fff, 7.27:1 on #f8fafc */

  /* Core Clinical Colors (2 core + 1 accent) */
  --rsgm-primary: #0f766e;          /* 5.47:1 with #fff (identitas klinis RSGM) */
  --rsgm-success: #047857;          /* 5.48:1 with #fff (status aktif/terisi/TTE sah) */
  --rsgm-accent: #1d4ed8;           /* 6.70:1 with #fff (CTA utama, tab aktif, focus ring) */
  --rsgm-accent-soft-bg: #e0f2fe;
  --rsgm-accent-soft-fg: #0369a1;   /* 5.17:1 on #e0f2fe */

  /* Semantic Status (paired with icon + text, never color alone) */
  --rsgm-warn-bg: #fffbeb;
  --rsgm-warn-fg: #92400e;          /* 6.84:1 on #fffbeb */
  --rsgm-warn-border: #f59e0b;
  --rsgm-danger-bg: #fef2f2;
  --rsgm-danger-fg: #b91c1c;        /* 5.91:1 on #fef2f2 */
  --rsgm-danger-border: #dc2626;
}
```

## Radii, Elevation & Decoration Rules
- **Radii:** `4px` untuk chip/badge status, `6px` untuk tombol/input/select, `8px` untuk panel/shell dan sticky action bar. Hindari elemen berbentuk pil (`30px` / `50px`) di seluruh layar.
- **Elevation:** Panel dan kartu pada halaman duduk datar (`border: 1px solid var(--rsgm-border-subtle)` tanpa drop shadow berat). Shadow hanya dipakai sebagai penanda elevasi pada lapisan mengambang (dropdown/popover, modal, sticky action bar).
- **Glassmorphism:** Tidak dipakai sebagai default halaman; sticky bar memakai permukaan solid `#ffffff` dengan border kontras tinggi agar teks status selalu terbaca.
- **Left Colored Stripes:** Dilarang sebagai dekorasi pada header seksi form; hanya dipakai pada banner status nyata (peringatan mode baca-saja, error, atau toast hasil aksi).

## Accessibility & Responsive Breakpoints
- **Focus & Keyboard (R-32):** Semua elemen interaktif memiliki `:focus-visible` outline `2px solid #1d4ed8` (`outline-offset: 2px`). Tidak ada `outline: none` tanpa pengganti. Modal/popover dapat ditutup dengan `Escape`.
- **Affordances (R-39):** Elemen interaktif aktif memakai `cursor: pointer`, elemen nonaktif memakai `cursor: not-allowed`, tombol ikon memiliki `aria-label`, dan ikon dekoratif memakai `aria-hidden="true"`.
- **Responsive Reflow (R-03):**
  - Desktop (`>= 1024px`): rail identitas pasien 3 kolom + lembar kerja 9 kolom, toolbar satu baris.
  - Tablet (`768px` sampai `1023px`): rail pasien di atas dalam grid ringkas 2 kolom, lembar kerja penuh 100% lebar, toolbar membungkus rapi.
  - Mobile (`< 768px`): satu kolom penuh tanpa overflow horizontal, tabel lebar tetap dalam scroll container tersendiri (`overflow-x: auto`), target sentuh minimal `44px x 44px` dengan jarak antar tombol minimal `8px`, dan `padding-bottom` halaman memberi ruang aman agar sticky bar tidak menutupi tombol simpan.
