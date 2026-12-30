<?php
/**
 * ==========================================================================
 * ESS - Eczane Stok Otomasyon Sistemi | PDO Veritabanı Bağlantı Modülü
 * --------------------------------------------------------------------------
 * Özellikler:
 * 1. Orijinal proje kodlarında (eczane_kodlari.php) TEK BİR KARAKTER BİLE
 *    değişiklik yapmadan tüm verileri gerçek veritabanı tablolarına bağlar.
 * 2. XAMPP / WAMP MySQL & MariaDB (Port 3306 ve 3307) otomatik algılanır,
 *    "ess_eczane_db" veritabanı ve tüm tablolar ilk çalışmada otomatik kurulur.
 * 3. MySQL servisi kapalıysa sistem hata vermez; otomatik olarak yerel PDO SQLite
 *    veritabanına (veritabani/ess_eczane.sqlite) bağlanarak verileri kalıcı tutar.
 *    MySQL daha sonra açıldığında veriler otomatik olarak MySQL'e aktarılır.
 * ==========================================================================
 */

if (defined('ESS_VERITABANI_AKTIF')) {
    return;
}
define('ESS_VERITABANI_AKTIF', true);

date_default_timezone_set('Europe/Istanbul');

// ==========================================================================
// 1. VERİTABANI BAĞLANTI AYARLARI (XAMPP / WAMP / MySQL)
// ==========================================================================
$ESS_DB_AYARLARI = [
    'host'       => '127.0.0.1',
    'portlar'    => [3306, 3308, 3307], // MySQL (3306) ve MariaDB (3308/3307) otomatik taranır
    'kullanici'  => 'root',
    'sifre'      => '',
    'veritabani' => 'ess_eczane_db',
    'karakter'   => 'utf8mb4',
    'sqlite_yol' => __DIR__ . '/veritabani/ess_eczane.sqlite',
];

/**
 * Veritabanı bağlantısını kurar ve tabloları hazırlar.
 *
 * @return array{pdo: PDO, surucu: string, detay: string}
 */
function essVeritabaniBaglan(array $ayarlar): array
{
    // Önce MySQL / MariaDB portlarını hızlıca kontrol et
    if (extension_loaded('pdo_mysql')) {
        foreach ($ayarlar['portlar'] as $port) {
            $soket = @fsockopen($ayarlar['host'], (int)$port, $errno, $errstr, 0.15);
            if ($soket !== false) {
                fclose($soket);
                try {
                    $dsnSunucu = sprintf(
                        'mysql:host=%s;port=%d;charset=%s',
                        $ayarlar['host'],
                        (int)$port,
                        $ayarlar['karakter']
                    );
                    $secenekler = [
                        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES   => false,
                    ];

                    $geciciPdo = new PDO($dsnSunucu, $ayarlar['kullanici'], $ayarlar['sifre'], $secenekler);
                    $dbAdi = preg_replace('/[^a-zA-Z0-9_]/', '', $ayarlar['veritabani']);
                    $geciciPdo->exec(
                        "CREATE DATABASE IF NOT EXISTS `{$dbAdi}` CHARACTER SET utf8mb4 COLLATE utf8mb4_turkish_ci"
                    );
                    $geciciPdo = null;

                    $dsnDb = sprintf(
                        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                        $ayarlar['host'],
                        (int)$port,
                        $dbAdi,
                        $ayarlar['karakter']
                    );
                    $pdo = new PDO($dsnDb, $ayarlar['kullanici'], $ayarlar['sifre'], $secenekler);
                    essTablolariOlustur($pdo, 'mysql');

                    // Eğer SQLite'ta önceden kayıtlı veri varsa ve MySQL henüz boşsa otomatik aktar
                    if (is_file($ayarlar['sqlite_yol']) && extension_loaded('pdo_sqlite')) {
                        essSqliteVerisiniMysqleAktar($ayarlar['sqlite_yol'], $pdo);
                    }

                    return [
                        'pdo'    => $pdo,
                        'surucu' => 'mysql',
                        'detay'  => "MySQL ({$ayarlar['host']}:{$port} / {$dbAdi})",
                    ];
                } catch (Throwable $e) {
                    // Bu portta kimlik doğrulama/bağlantı başarısızsa sıradaki seçeneğe geç
                }
            }
        }
    }

    // MySQL kapalıysa yerel PDO SQLite veritabanını devreye al
    $klasor = dirname($ayarlar['sqlite_yol']);
    if (!is_dir($klasor)) {
        @mkdir($klasor, 0777, true);
    }

    $pdo = new PDO('sqlite:' . $ayarlar['sqlite_yol'], null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    essTablolariOlustur($pdo, 'sqlite');

    return [
        'pdo'    => $pdo,
        'surucu' => 'sqlite',
        'detay'  => 'SQLite Yerel Veritabanı (veritabani/ess_eczane.sqlite)',
    ];
}

/**
 * Uygulamanın ihtiyaç duyduğu 6 tabloyu MySQL veya SQLite üzerinde oluşturur.
 */
function essTablolariOlustur(PDO $pdo, string $surucu): void
{
    if ($surucu === 'mysql') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `kullanicilar` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `kadi` VARCHAR(100) NOT NULL UNIQUE,
                `sifre` VARCHAR(255) NOT NULL,
                `adsoyad` VARCHAR(150) NOT NULL,
                `kayit_tarihi` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `stok_tablosu` (
                `kayit_id` INT AUTO_INCREMENT PRIMARY KEY,
                `id` INT NOT NULL,
                `sira_no` INT NOT NULL DEFAULT 1000,
                `barkod` VARCHAR(50) NOT NULL,
                `ad` VARCHAR(255) NOT NULL,
                `kategori` VARCHAR(100) NOT NULL,
                `tedarikci` VARCHAR(150) NOT NULL,
                `adet` INT NOT NULL DEFAULT 0,
                `fiyat` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `skt` DATE NOT NULL,
                INDEX `idx_stok_sira` (`sira_no`),
                INDEX `idx_stok_barkod` (`barkod`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `satis_tablosu` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `ilac` VARCHAR(255) NOT NULL,
                `adet` INT NOT NULL,
                `tutar` DECIMAL(10,2) NOT NULL,
                `tarih` VARCHAR(30) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `recete_tablosu` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `tc` VARCHAR(20) NOT NULL,
                `hasta` VARCHAR(150) NOT NULL,
                `tur` VARCHAR(100) NOT NULL,
                `ilac` VARCHAR(255) NOT NULL,
                `tarih` VARCHAR(30) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `islem_loglari` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `tip` VARCHAR(100) NOT NULL,
                `detay` TEXT NOT NULL,
                `zaman` VARCHAR(30) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `oturumlar` (
                `session_id` VARCHAR(128) PRIMARY KEY,
                `oturum_acik` TINYINT NOT NULL DEFAULT 0,
                `aktif_kullanici` VARCHAR(150) NOT NULL DEFAULT '',
                `son_erisim` INT NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS kullanicilar (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kadi TEXT NOT NULL UNIQUE,
                sifre TEXT NOT NULL,
                adsoyad TEXT NOT NULL,
                kayit_tarihi TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS stok_tablosu (
                kayit_id INTEGER PRIMARY KEY AUTOINCREMENT,
                id INTEGER NOT NULL,
                sira_no INTEGER NOT NULL DEFAULT 1000,
                barkod TEXT NOT NULL,
                ad TEXT NOT NULL,
                kategori TEXT NOT NULL,
                tedarikci TEXT NOT NULL,
                adet INTEGER NOT NULL DEFAULT 0,
                fiyat REAL NOT NULL DEFAULT 0,
                skt TEXT NOT NULL
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS satis_tablosu (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ilac TEXT NOT NULL,
                adet INTEGER NOT NULL,
                tutar REAL NOT NULL,
                tarih TEXT NOT NULL
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS recete_tablosu (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tc TEXT NOT NULL,
                hasta TEXT NOT NULL,
                tur TEXT NOT NULL,
                ilac TEXT NOT NULL,
                tarih TEXT NOT NULL
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS islem_loglari (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tip TEXT NOT NULL,
                detay TEXT NOT NULL,
                zaman TEXT NOT NULL
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS oturumlar (
                session_id TEXT PRIMARY KEY,
                oturum_acik INTEGER NOT NULL DEFAULT 0,
                aktif_kullanici TEXT NOT NULL DEFAULT '',
                son_erisim INTEGER NOT NULL DEFAULT 0
            )
        ");
    }
}

/**
 * MySQL ilk kez açıldığında boşsa ve yerel SQLite dosyasında kayıtlar varsa MySQL'e taşır.
 */
function essSqliteVerisiniMysqleAktar(string $sqliteYol, PDO $mysqlPdo): void
{
    try {
        $mysqlStokSayisi = (int)$mysqlPdo->query('SELECT COUNT(*) FROM stok_tablosu')->fetchColumn();
        $mysqlKullaniciSayisi = (int)$mysqlPdo->query('SELECT COUNT(*) FROM kullanicilar')->fetchColumn();
        if ($mysqlStokSayisi > 0 || $mysqlKullaniciSayisi > 0) {
            return;
        }

        $sqlitePdo = new PDO('sqlite:' . $sqliteYol, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        $sqliteStokSayisi = (int)$sqlitePdo->query('SELECT COUNT(*) FROM stok_tablosu')->fetchColumn();
        if ($sqliteStokSayisi === 0) {
            return;
        }

        $mysqlPdo->beginTransaction();

        $stmtK = $mysqlPdo->prepare('INSERT INTO kullanicilar (kadi, sifre, adsoyad) VALUES (?, ?, ?)');
        foreach ($sqlitePdo->query('SELECT kadi, sifre, adsoyad FROM kullanicilar ORDER BY id ASC') as $r) {
            $stmtK->execute([$r['kadi'], $r['sifre'], $r['adsoyad']]);
        }

        $stmtS = $mysqlPdo->prepare(
            'INSERT INTO stok_tablosu (id, sira_no, barkod, ad, kategori, tedarikci, adet, fiyat, skt) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($sqlitePdo->query('SELECT id, sira_no, barkod, ad, kategori, tedarikci, adet, fiyat, skt FROM stok_tablosu ORDER BY sira_no ASC, kayit_id ASC') as $r) {
            $stmtS->execute([$r['id'], $r['sira_no'], $r['barkod'], $r['ad'], $r['kategori'], $r['tedarikci'], $r['adet'], $r['fiyat'], $r['skt']]);
        }

        $stmtSatis = $mysqlPdo->prepare('INSERT INTO satis_tablosu (ilac, adet, tutar, tarih) VALUES (?, ?, ?, ?)');
        foreach ($sqlitePdo->query('SELECT ilac, adet, tutar, tarih FROM satis_tablosu ORDER BY id ASC') as $r) {
            $stmtSatis->execute([$r['ilac'], $r['adet'], $r['tutar'], $r['tarih']]);
        }

        $stmtRecete = $mysqlPdo->prepare('INSERT INTO recete_tablosu (tc, hasta, tur, ilac, tarih) VALUES (?, ?, ?, ?, ?)');
        foreach ($sqlitePdo->query('SELECT tc, hasta, tur, ilac, tarih FROM recete_tablosu ORDER BY id ASC') as $r) {
            $stmtRecete->execute([$r['tc'], $r['hasta'], $r['tur'], $r['ilac'], $r['tarih']]);
        }

        $stmtLog = $mysqlPdo->prepare('INSERT INTO islem_loglari (tip, detay, zaman) VALUES (?, ?, ?)');
        foreach ($sqlitePdo->query('SELECT tip, detay, zaman FROM islem_loglari ORDER BY id ASC') as $r) {
            $stmtLog->execute([$r['tip'], $r['detay'], $r['zaman']]);
        }

        $stmtOturum = $mysqlPdo->prepare('INSERT INTO oturumlar (session_id, oturum_acik, aktif_kullanici, son_erisim) VALUES (?, ?, ?, ?)');
        foreach ($sqlitePdo->query('SELECT session_id, oturum_acik, aktif_kullanici, son_erisim FROM oturumlar') as $r) {
            $stmtOturum->execute([$r['session_id'], $r['oturum_acik'], $r['aktif_kullanici'], $r['son_erisim']]);
        }

        $mysqlPdo->commit();
    } catch (Throwable $e) {
        if ($mysqlPdo->inTransaction()) {
            $mysqlPdo->rollBack();
        }
    }
}

/**
 * Orijinal kodun kullandığı $_SESSION yapısını şeffaf biçimde gerçek SQL tablolarına
 * bağlayan özel PHP Oturum ve Veritabanı Senkronizasyon Yöneticisi.
 */
class EssVeritabaniOturumYoneticisi implements SessionHandlerInterface
{
    private PDO $pdo;
    private array $oncekiOturum = ['mevcut' => false, 'oturum_acik' => 0, 'aktif_kullanici' => ''];
    private array $oncekiKullanicilar = [];
    private array $oncekiStok = [];
    private array $oncekiSatis = [];
    private array $oncekiRecete = [];
    private array $oncekiLoglar = [];

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $oturumVerisi = [
            'oturum_acik'     => false,
            'aktif_kullanici' => '',
        ];

        // 1. Aktif tarayıcı oturum durumu
        $stmtOturum = $this->pdo->prepare('SELECT oturum_acik, aktif_kullanici FROM oturumlar WHERE session_id = ?');
        $stmtOturum->execute([$id]);
        $oturumSatir = $stmtOturum->fetch();
        if ($oturumSatir) {
            $oturumVerisi['oturum_acik'] = ((int)$oturumSatir['oturum_acik'] === 1);
            $oturumVerisi['aktif_kullanici'] = (string)$oturumSatir['aktif_kullanici'];
            $this->oncekiOturum = [
                'mevcut'          => true,
                'oturum_acik'     => (int)$oturumSatir['oturum_acik'],
                'aktif_kullanici' => (string)$oturumSatir['aktif_kullanici'],
            ];
        } else {
            $this->oncekiOturum = ['mevcut' => false, 'oturum_acik' => 0, 'aktif_kullanici' => ''];
        }

        // 2. Kullanıcılar tablosu (Tablo boşsa unset bırakılır ki orijinal kod varsayılan admin/eczaci eklesin)
        $this->oncekiKullanicilar = [];
        $kullaniciSatirlari = $this->pdo->query('SELECT id, kadi, sifre, adsoyad FROM kullanicilar ORDER BY id ASC')->fetchAll();
        if (count($kullaniciSatirlari) > 0) {
            $kullanicilar = [];
            foreach ($kullaniciSatirlari as $r) {
                $ogeler = $this->kullaniciNormalize($r);
                $kullanicilar[] = $ogeler;
                $this->oncekiKullanicilar[] = ['db_id' => (int)$r['id'], 'veri' => $ogeler];
            }
            $oturumVerisi['kullanicilar'] = $kullanicilar;
        }

        // 3. Stok tablosu (Tablo boşsa unset bırakılır ki orijinal kod 155 ilacı üretsin)
        $this->oncekiStok = [];
        $stokSatirlari = $this->pdo->query(
            'SELECT kayit_id, id, sira_no, barkod, ad, kategori, tedarikci, adet, fiyat, skt FROM stok_tablosu ORDER BY sira_no ASC, kayit_id ASC'
        )->fetchAll();
        if (count($stokSatirlari) > 0) {
            $stoklar = [];
            foreach ($stokSatirlari as $r) {
                // phpMyAdmin üzerinden doğrudan eklenmiş ve id=0 bırakılmış satırları otomatik düzelt
                if ((int)$r['id'] <= 0) {
                    $r['id'] = (int)$r['kayit_id'];
                }
                $ogeler = $this->stokNormalize($r);
                $stoklar[] = $ogeler;
                $this->oncekiStok[] = [
                    'kayit_id' => (int)$r['kayit_id'],
                    'sira_no'  => (int)$r['sira_no'],
                    'veri'     => $ogeler,
                ];
            }
            $oturumVerisi['stok_tablosu'] = $stoklar;
        }

        // 4. Satış tablosu
        $this->oncekiSatis = [];
        $satislar = [];
        foreach ($this->pdo->query('SELECT id, ilac, adet, tutar, tarih FROM satis_tablosu ORDER BY id ASC') as $r) {
            $ogeler = $this->satisNormalize($r);
            $satislar[] = $ogeler;
            $this->oncekiSatis[] = ['db_id' => (int)$r['id'], 'veri' => $ogeler];
        }
        $oturumVerisi['satis_tablosu'] = $satislar;

        // 5. Reçete tablosu
        $this->oncekiRecete = [];
        $receteler = [];
        foreach ($this->pdo->query('SELECT id, tc, hasta, tur, ilac, tarih FROM recete_tablosu ORDER BY id ASC') as $r) {
            $ogeler = $this->receteNormalize($r);
            $receteler[] = $ogeler;
            $this->oncekiRecete[] = ['db_id' => (int)$r['id'], 'veri' => $ogeler];
        }
        $oturumVerisi['recete_tablosu'] = $receteler;

        // 6. İşlem logları tablosu (En yeni kayıt en üstte: index 0)
        $this->oncekiLoglar = [];
        $loglar = [];
        foreach ($this->pdo->query('SELECT id, tip, detay, zaman FROM islem_loglari ORDER BY id DESC') as $r) {
            $ogeler = $this->logNormalize($r);
            $loglar[] = $ogeler;
            $this->oncekiLoglar[] = ['db_id' => (int)$r['id'], 'veri' => $ogeler];
        }
        $oturumVerisi['islem_loglari'] = $loglar;

        return $this->oturumKodla($oturumVerisi);
    }

    public function write(string $id, string $data): bool
    {
        $sonraki = $this->oturumCoz($data);

        try {
            $this->pdo->beginTransaction();

            $this->oturumSenkronizeEt($id, $sonraki);
            $this->kullanicilariSenkronizeEt($sonraki['kullanicilar'] ?? []);
            $this->stokSenkronizeEt($sonraki['stok_tablosu'] ?? []);
            $this->satisSenkronizeEt($sonraki['satis_tablosu'] ?? []);
            $this->receteSenkronizeEt($sonraki['recete_tablosu'] ?? []);
            $this->logSenkronizeEt($sonraki['islem_loglari'] ?? []);

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return false;
        }
    }

    public function destroy(string $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM oturumlar WHERE session_id = ?');
        $stmt->execute([$id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        $esik = time() - $max_lifetime;
        $stmt = $this->pdo->prepare('DELETE FROM oturumlar WHERE son_erisim < ? AND oturum_acik = 0');
        $stmt->execute([$esik]);
        return $stmt->rowCount();
    }

    // ----------------------------------------------------------------------
    // TABLO SENKRONİZASYON METOTLARI (Sadece değişen kayıtları SQL'e yazar)
    // ----------------------------------------------------------------------

    private function oturumSenkronizeEt(string $sessionId, array $sonraki): void
    {
        $acik = !empty($sonraki['oturum_acik']) ? 1 : 0;
        $kullanici = (string)($sonraki['aktif_kullanici'] ?? '');

        if (!$this->oncekiOturum['mevcut'] && $acik === 0 && $kullanici === '') {
            return;
        }

        if (
            $this->oncekiOturum['mevcut']
            && $this->oncekiOturum['oturum_acik'] === $acik
            && $this->oncekiOturum['aktif_kullanici'] === $kullanici
        ) {
            return;
        }

        $kontrol = $this->pdo->prepare('SELECT COUNT(*) FROM oturumlar WHERE session_id = ?');
        $kontrol->execute([$sessionId]);
        if ((int)$kontrol->fetchColumn() > 0) {
            $upd = $this->pdo->prepare(
                'UPDATE oturumlar SET oturum_acik = ?, aktif_kullanici = ?, son_erisim = ? WHERE session_id = ?'
            );
            $upd->execute([$acik, $kullanici, time(), $sessionId]);
        } else {
            $ins = $this->pdo->prepare(
                'INSERT INTO oturumlar (session_id, oturum_acik, aktif_kullanici, son_erisim) VALUES (?, ?, ?, ?)'
            );
            $ins->execute([$sessionId, $acik, $kullanici, time()]);
        }
    }

    private function kullanicilariSenkronizeEt(array $hamListe): void
    {
        $sonraki = array_map([$this, 'kullaniciNormalize'], array_values($hamListe));
        $onceki = array_column($this->oncekiKullanicilar, 'veri');
        if ($sonraki === $onceki) {
            return;
        }

        $oncekiHarita = [];
        foreach ($this->oncekiKullanicilar as $kayit) {
            $oncekiHarita[$kayit['veri']['kadi']] = $kayit;
        }

        $sonrakiKadilar = [];
        $stmtIns = $this->pdo->prepare('INSERT INTO kullanicilar (kadi, sifre, adsoyad) VALUES (?, ?, ?)');
        $stmtUpd = $this->pdo->prepare('UPDATE kullanicilar SET sifre = ?, adsoyad = ? WHERE id = ?');

        foreach ($sonraki as $u) {
            $kadi = $u['kadi'];
            if ($kadi === '') {
                continue;
            }
            $sonrakiKadilar[$kadi] = true;
            if (!isset($oncekiHarita[$kadi])) {
                $stmtIns->execute([$u['kadi'], $u['sifre'], $u['adsoyad']]);
            } elseif ($oncekiHarita[$kadi]['veri'] !== $u) {
                $stmtUpd->execute([$u['sifre'], $u['adsoyad'], $oncekiHarita[$kadi]['db_id']]);
            }
        }

        $stmtDel = $this->pdo->prepare('DELETE FROM kullanicilar WHERE id = ?');
        foreach ($oncekiHarita as $kadi => $kayit) {
            if (!isset($sonrakiKadilar[$kadi])) {
                $stmtDel->execute([$kayit['db_id']]);
            }
        }
    }

    private function stokSenkronizeEt(array $hamListe): void
    {
        $sonraki = array_map([$this, 'stokNormalize'], array_values($hamListe));
        $onceki = array_column($this->oncekiStok, 'veri');
        if ($sonraki === $onceki) {
            return;
        }

        $nOnceki = count($onceki);
        $nSonraki = count($sonraki);

        // Durum A: Adet/fiyat/bilgi güncellemesi (Stok ikmal, POS satış, satış iptali iadesi)
        if ($nOnceki > 0 && $nOnceki === $nSonraki) {
            $stmtUpd = $this->pdo->prepare(
                'UPDATE stok_tablosu SET id = ?, barkod = ?, ad = ?, kategori = ?, tedarikci = ?, adet = ?, fiyat = ?, skt = ? WHERE kayit_id = ?'
            );
            for ($i = 0; $i < $nSonraki; $i++) {
                if ($sonraki[$i] !== $onceki[$i]) {
                    $u = $this->referansEzilmesiniKoru($i, $onceki, $sonraki);
                    $stmtUpd->execute([
                        $u['id'],
                        $u['barkod'],
                        $u['ad'],
                        $u['kategori'],
                        $u['tedarikci'],
                        $u['adet'],
                        $u['fiyat'],
                        $u['skt'],
                        $this->oncekiStok[$i]['kayit_id'],
                    ]);
                }
            }
            return;
        }

        // Durum B: Yeni ilaç/krem eklendi (array_unshift ile listenin en başına 1 kayıt eklendi)
        if ($nOnceki > 0 && $nSonraki === $nOnceki + 1 && array_slice($sonraki, 1) === $onceki) {
            $siraNolari = array_column($this->oncekiStok, 'sira_no');
            $yeniSiraNo = min($siraNolari) - 1;
            $u = $sonraki[0];
            $stmtIns = $this->pdo->prepare(
                'INSERT INTO stok_tablosu (id, sira_no, barkod, ad, kategori, tedarikci, adet, fiyat, skt) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmtIns->execute([
                $u['id'],
                $yeniSiraNo,
                $u['barkod'],
                $u['ad'],
                $u['kategori'],
                $u['tedarikci'],
                $u['adet'],
                $u['fiyat'],
                $u['skt'],
            ]);
            return;
        }

        // Durum C: Tek bir ürün silindi (?sil_id=...)
        if ($nOnceki > 0 && $nSonraki === $nOnceki - 1) {
            $silinenIndeks = $this->silinenIndeksiBul($onceki, $sonraki);
            if ($silinenIndeks !== null) {
                $stmtDel = $this->pdo->prepare('DELETE FROM stok_tablosu WHERE kayit_id = ?');
                $stmtDel->execute([$this->oncekiStok[$silinenIndeks]['kayit_id']]);
                return;
            }
        }

        // Durum D: İlk kurulum (155 ilacın ilk kez oluşturulması) veya toplu yenileme
        $this->pdo->exec('DELETE FROM stok_tablosu');
        $stmtIns = $this->pdo->prepare(
            'INSERT INTO stok_tablosu (id, sira_no, barkod, ad, kategori, tedarikci, adet, fiyat, skt) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($sonraki as $indeks => $u) {
            $stmtIns->execute([
                $u['id'],
                1000 + $indeks,
                $u['barkod'],
                $u['ad'],
                $u['kategori'],
                $u['tedarikci'],
                $u['adet'],
                $u['fiyat'],
                $u['skt'],
            ]);
        }
    }

    private function satisSenkronizeEt(array $hamListe): void
    {
        $sonraki = array_map([$this, 'satisNormalize'], array_values($hamListe));
        $onceki = array_column($this->oncekiSatis, 'veri');
        if ($sonraki === $onceki) {
            return;
        }

        $nOnceki = count($onceki);
        $nSonraki = count($sonraki);

        // Yeni POS satışı eklendi
        if ($nSonraki === $nOnceki + 1 && array_slice($sonraki, 0, $nOnceki) === $onceki) {
            $s = $sonraki[$nSonraki - 1];
            $stmt = $this->pdo->prepare('INSERT INTO satis_tablosu (ilac, adet, tutar, tarih) VALUES (?, ?, ?, ?)');
            $stmt->execute([$s['ilac'], $s['adet'], $s['tutar'], $s['tarih']]);
            return;
        }

        // Satış iptal edildi (?satis_sil_key=...)
        if ($nOnceki > 0 && $nSonraki === $nOnceki - 1) {
            $silinenIndeks = $this->silinenIndeksiBul($onceki, $sonraki);
            if ($silinenIndeks !== null) {
                $stmt = $this->pdo->prepare('DELETE FROM satis_tablosu WHERE id = ?');
                $stmt->execute([$this->oncekiSatis[$silinenIndeks]['db_id']]);
                return;
            }
        }

        $this->pdo->exec('DELETE FROM satis_tablosu');
        $stmt = $this->pdo->prepare('INSERT INTO satis_tablosu (ilac, adet, tutar, tarih) VALUES (?, ?, ?, ?)');
        foreach ($sonraki as $s) {
            $stmt->execute([$s['ilac'], $s['adet'], $s['tutar'], $s['tarih']]);
        }
    }

    private function receteSenkronizeEt(array $hamListe): void
    {
        $sonraki = array_map([$this, 'receteNormalize'], array_values($hamListe));
        $onceki = array_column($this->oncekiRecete, 'veri');
        if ($sonraki === $onceki) {
            return;
        }

        $nOnceki = count($onceki);
        $nSonraki = count($sonraki);

        // Yeni reçete eklendi
        if ($nSonraki === $nOnceki + 1 && array_slice($sonraki, 0, $nOnceki) === $onceki) {
            $r = $sonraki[$nSonraki - 1];
            $stmt = $this->pdo->prepare('INSERT INTO recete_tablosu (tc, hasta, tur, ilac, tarih) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$r['tc'], $r['hasta'], $r['tur'], $r['ilac'], $r['tarih']]);
            return;
        }

        // Reçete silindi (?recete_sil_key=...)
        if ($nOnceki > 0 && $nSonraki === $nOnceki - 1) {
            $silinenIndeks = $this->silinenIndeksiBul($onceki, $sonraki);
            if ($silinenIndeks !== null) {
                $stmt = $this->pdo->prepare('DELETE FROM recete_tablosu WHERE id = ?');
                $stmt->execute([$this->oncekiRecete[$silinenIndeks]['db_id']]);
                return;
            }
        }

        $this->pdo->exec('DELETE FROM recete_tablosu');
        $stmt = $this->pdo->prepare('INSERT INTO recete_tablosu (tc, hasta, tur, ilac, tarih) VALUES (?, ?, ?, ?, ?)');
        foreach ($sonraki as $r) {
            $stmt->execute([$r['tc'], $r['hasta'], $r['tur'], $r['ilac'], $r['tarih']]);
        }
    }

    private function logSenkronizeEt(array $hamListe): void
    {
        $sonraki = array_map([$this, 'logNormalize'], array_values($hamListe));
        $onceki = array_column($this->oncekiLoglar, 'veri');
        if ($sonraki === $onceki) {
            return;
        }

        $eklenenSayisi = count($sonraki) - count($onceki);
        if ($eklenenSayisi > 0 && array_slice($sonraki, $eklenenSayisi) === $onceki) {
            $stmt = $this->pdo->prepare('INSERT INTO islem_loglari (tip, detay, zaman) VALUES (?, ?, ?)');
            for ($i = $eklenenSayisi - 1; $i >= 0; $i--) {
                $l = $sonraki[$i];
                $stmt->execute([$l['tip'], $l['detay'], $l['zaman']]);
            }
            return;
        }

        $this->pdo->exec('DELETE FROM islem_loglari');
        $stmt = $this->pdo->prepare('INSERT INTO islem_loglari (tip, detay, zaman) VALUES (?, ?, ?)');
        for ($i = count($sonraki) - 1; $i >= 0; $i--) {
            $l = $sonraki[$i];
            $stmt->execute([$l['tip'], $l['detay'], $l['zaman']]);
        }
    }

    // ----------------------------------------------------------------------
    // YARDIMCI NORMALİZASYON VE KODLAMA METOTLARI
    // ----------------------------------------------------------------------

    /**
     * Orijinal koddaki foreach (&$urun) referansının sayfa sonundaki HTML select
     * döngüsünde ezilmesi durumunda ürün kimliğini koruyup doğru stok adedini hesaplar.
     */
    private function referansEzilmesiniKoru(int $i, array $onceki, array $sonraki): array
    {
        $n = count($sonraki);
        $hedef = $sonraki[$i];
        $eski = $onceki[$i];

        $ezilmisMi = false;
        if ($n >= 2) {
            if ($i < $n - 1 && $hedef === $sonraki[$n - 1] && $eski['barkod'] !== $hedef['barkod']) {
                $ezilmisMi = true;
            } elseif ($i === $n - 1 && $hedef === $sonraki[$n - 2] && $eski['barkod'] !== $hedef['barkod']) {
                $ezilmisMi = true;
            }
        }

        if (!$ezilmisMi) {
            return $hedef;
        }

        $korunan = $eski;
        $islem = (string)($_POST['islem'] ?? '');

        if ($islem === 'stok_artir') {
            $korunan['adet'] = $eski['adet'] + max(0, (int)($_POST['eklenen_adet'] ?? 0));
        } elseif ($islem === 'ilac_satis') {
            $satisAdedi = max(0, (int)($_POST['satis_adedi'] ?? 0));
            if ($eski['adet'] >= $satisAdedi) {
                $korunan['adet'] = $eski['adet'] - $satisAdedi;
            }
        } elseif (isset($_GET['satis_sil_key'])) {
            $satisKey = (int)$_GET['satis_sil_key'];
            if (isset($this->oncekiSatis[$satisKey])) {
                $korunan['adet'] = $eski['adet'] + (int)$this->oncekiSatis[$satisKey]['veri']['adet'];
            }
        }

        return $korunan;
    }

    private function silinenIndeksiBul(array $onceki, array $sonraki): ?int
    {
        $nOnceki = count($onceki);
        $nSonraki = count($sonraki);
        if ($nSonraki !== $nOnceki - 1) {
            return null;
        }

        $k = $nSonraki;
        for ($i = 0; $i < $nSonraki; $i++) {
            if ($onceki[$i] !== $sonraki[$i]) {
                $k = $i;
                break;
            }
        }

        $kalan = array_merge(array_slice($onceki, 0, $k), array_slice($onceki, $k + 1));
        return ($kalan === $sonraki) ? $k : null;
    }

    private function kullaniciNormalize(array $u): array
    {
        return [
            'kadi'    => (string)($u['kadi'] ?? ''),
            'sifre'   => (string)($u['sifre'] ?? ''),
            'adsoyad' => (string)($u['adsoyad'] ?? ''),
        ];
    }

    private function stokNormalize(array $s): array
    {
        $skt = trim((string)($s['skt'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $skt)) {
            $zaman = strtotime($skt);
            $skt = ($zaman !== false) ? date('Y-m-d', $zaman) : date('Y-m-d');
        }

        return [
            'id'        => (int)($s['id'] ?? 0),
            'barkod'    => (string)($s['barkod'] ?? ''),
            'ad'        => (string)($s['ad'] ?? ''),
            'kategori'  => (string)($s['kategori'] ?? ''),
            'tedarikci' => (string)($s['tedarikci'] ?? 'Merkez Depo'),
            'adet'      => (int)($s['adet'] ?? 0),
            'fiyat'     => round((float)($s['fiyat'] ?? 0), 2),
            'skt'       => $skt,
        ];
    }

    private function satisNormalize(array $s): array
    {
        return [
            'ilac'  => (string)($s['ilac'] ?? ''),
            'adet'  => (int)($s['adet'] ?? 0),
            'tutar' => round((float)($s['tutar'] ?? 0), 2),
            'tarih' => (string)($s['tarih'] ?? ''),
        ];
    }

    private function receteNormalize(array $r): array
    {
        return [
            'tc'    => (string)($r['tc'] ?? ''),
            'hasta' => (string)($r['hasta'] ?? ''),
            'tur'   => (string)($r['tur'] ?? ''),
            'ilac'  => (string)($r['ilac'] ?? ''),
            'tarih' => (string)($r['tarih'] ?? ''),
        ];
    }

    private function logNormalize(array $l): array
    {
        return [
            'tip'   => (string)($l['tip'] ?? ''),
            'detay' => (string)($l['detay'] ?? ''),
            'zaman' => (string)($l['zaman'] ?? ''),
        ];
    }

    private function oturumKodla(array $veri): string
    {
        if (ini_get('session.serialize_handler') === 'php_serialize') {
            return serialize($veri);
        }
        $cikti = '';
        foreach ($veri as $anahtar => $deger) {
            $cikti .= $anahtar . '|' . serialize($deger);
        }
        return $cikti;
    }

    private function oturumCoz(string $hamVeri): array
    {
        if (ini_get('session.serialize_handler') === 'php_serialize') {
            $cozulen = @unserialize($hamVeri);
            return is_array($cozulen) ? $cozulen : ($_SESSION ?? []);
        }
        return $_SESSION ?? [];
    }
}

// ==========================================================================
// 2. BAĞLANTIYI BAŞLAT VE OTURUM YÖNETİCİSİNİ KAYDET
// ==========================================================================
$essBaglantiBilgisi = essVeritabaniBaglan($ESS_DB_AYARLARI);

if (session_status() === PHP_SESSION_NONE) {
    @ini_set('session.serialize_handler', 'php_serialize');
    $essYoneticisi = new EssVeritabaniOturumYoneticisi($essBaglantiBilgisi['pdo']);
    session_set_save_handler($essYoneticisi, true);
}

// Eğer veritabani.php tarayıcıdan doğrudan açıldıysa bağlantı kontrol sayfasını göster
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    $pdoTest = $essBaglantiBilgisi['pdo'];
    $sayilar = [
        'kullanicilar'   => (int)$pdoTest->query('SELECT COUNT(*) FROM kullanicilar')->fetchColumn(),
        'stok_tablosu'   => (int)$pdoTest->query('SELECT COUNT(*) FROM stok_tablosu')->fetchColumn(),
        'satis_tablosu'  => (int)$pdoTest->query('SELECT COUNT(*) FROM satis_tablosu')->fetchColumn(),
        'recete_tablosu' => (int)$pdoTest->query('SELECT COUNT(*) FROM recete_tablosu')->fetchColumn(),
        'islem_loglari'  => (int)$pdoTest->query('SELECT COUNT(*) FROM islem_loglari')->fetchColumn(),
    ];
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="tr"><head><meta charset="UTF-8"><title>ESS Veritabanı Bağlantı Durumu</title>';
    echo '<style>body{font-family:Segoe UI,sans-serif;background:#f0fdf4;color:#0f172a;padding:2.5rem;}';
    echo '.box{max-width:640px;margin:auto;background:#fff;border:1px solid #bbf7d0;border-radius:16px;padding:2rem;box-shadow:0 12px 30px rgba(4,120,87,.08);}';
    echo 'h2{color:#047857;margin-top:0;}ul{line-height:1.9;padding-left:1.2rem;}a{display:inline-block;margin-top:1rem;background:#047857;color:#fff;text-decoration:none;padding:.75rem 1.4rem;border-radius:10px;font-weight:700;}</style></head><body>';
    echo '<div class="box"><h2>Veritabanı Bağlantısı Aktif</h2>';
    echo '<p><b>Aktif Bağlantı:</b> ' . htmlspecialchars($essBaglantiBilgisi['detay']) . '</p><ul>';
    foreach ($sayilar as $tablo => $adet) {
        echo '<li><b>' . htmlspecialchars($tablo) . ':</b> ' . $adet . ' kayıt</li>';
    }
    echo '</ul><a href="index.php">Uygulamayı Aç (index.php)</a></div></body></html>';
    exit;
}
