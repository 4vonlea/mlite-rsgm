<?php

namespace Systems\Lib;

/**
 * Helper terpusat untuk mengenali unit penunjang non-pemeriksaan klinis
 * (seperti Laboratorium Dental, Radiologi, Laboratorium Klinik, Farmasi/Apotek, CSU/CSSD)
 * agar tidak memicu peringatan palsu "SOAP Kosong" / "RME Tidak Lengkap".
 */
class RmePoliHelper
{
    /** @var array<int, string>|null */
    private static $cachedCodes = null;

    /**
     * Cek apakah suatu poliklinik termasuk unit penunjang non-SOAP.
     */
    public static function isPenunjangPoli(string $kdPoli, string $nmPoli = '', array $extraCodes = []): bool
    {
        $kd = strtoupper(trim($kdPoli));
        $nm = strtolower(trim($nmPoli));

        // Guard: Oral Diagnostic (OD / ODI) adalah unit skrining klinis, bukan penunjang non-SOAP
        if ($kd === 'OD' || $kd === 'ODI' || strpos($nm, 'oral diagnos') !== false) {
            return false;
        }

        $defaultCodes = ['LD', 'LAB', 'RAD', 'RADIOLOGI', 'FARMASI', 'APT', 'APOTEK', 'CSU', 'CSSD', 'GIZI', 'LAUNDRY'];
        foreach ($extraCodes as $ec) {
            $u = strtoupper(trim((string) $ec));
            if ($u !== '' && $u !== 'OD' && $u !== 'ODI') {
                $defaultCodes[] = $u;
            }
        }
        if ($kd !== '' && in_array($kd, $defaultCodes, true)) {
            return true;
        }

        if ($nm !== '') {
            $keywords = [
                'laboratorium',
                'lab dental',
                'lab. dental',
                'lab teknik',
                'dental lab',
                'radiologi',
                'farmasi',
                'apotek',
                'cssd',
                'csu',
                'laundry',
                'penunjang',
            ];
            foreach ($keywords as $kw) {
                if (strpos($nm, $kw) !== false) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Ambil daftar kode kd_poli unit penunjang dari tabel poliklinik + pengaturan radiologi/laboratorium.
     *
     * @return array<int, string>
     */
    public static function getPenunjangPoliCodes(\PDO $pdo, array $extraCodes = []): array
    {
        if (self::$cachedCodes !== null && empty($extraCodes)) {
            return self::$cachedCodes;
        }

        $extras = $extraCodes;
        try {
            $stSet = $pdo->query("SELECT field, value FROM mlite_settings WHERE module = 'settings' AND field IN ('radiologi', 'laboratorium')");
            if ($stSet) {
                foreach ($stSet->fetchAll(\PDO::FETCH_ASSOC) as $sr) {
                    $v = trim((string) ($sr['value'] ?? ''));
                    if ($v !== '') {
                        $extras[] = $v;
                    }
                }
            }
        } catch (\Throwable $e) {
        }

        $codes = [];
        try {
            $stPoli = $pdo->query("SELECT kd_poli, nm_poli FROM poliklinik");
            if ($stPoli) {
                foreach ($stPoli->fetchAll(\PDO::FETCH_ASSOC) as $pr) {
                    $kd = trim((string) ($pr['kd_poli'] ?? ''));
                    $nm = trim((string) ($pr['nm_poli'] ?? ''));
                    if ($kd !== '' && self::isPenunjangPoli($kd, $nm, $extras)) {
                        $codes[$kd] = $kd;
                    }
                }
            }
        } catch (\Throwable $e) {
        }

        foreach ($extras as $ec) {
            $v = trim((string) $ec);
            if ($v !== '' && strtoupper($v) !== 'OD' && strtoupper($v) !== 'ODI') {
                $codes[$v] = $v;
            }
        }

        $list = array_values($codes);
        if (empty($extraCodes)) {
            self::$cachedCodes = $list;
        }
        return $list;
    }

    /**
     * Reset cache internal (dipakai untuk unit test).
     */
    public static function resetCache(): void
    {
        self::$cachedCodes = null;
    }

    /**
     * Bangun potongan SQL aman: " AND <col> NOT IN (...)" untuk mengecualikan unit penunjang.
     */
    public static function buildExcludeSql(\PDO $pdo, string $columnExpr, array $extraCodes = []): string
    {
        $codes = self::getPenunjangPoliCodes($pdo, $extraCodes);
        if (empty($codes)) {
            return '';
        }
        $quoted = array_map(function ($c) use ($pdo) {
            return $pdo->quote($c);
        }, $codes);
        return ' AND ' . $columnExpr . ' NOT IN (' . implode(',', $quoted) . ')';
    }
}
