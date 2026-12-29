<?php
/**
 * ==========================================================================
 * [PHP KODLARI VE İŞ MANTIĞI MODÜLÜ - BAŞLANGIÇ]
 * Proje Adı: ESS - Eczane Stok Otomasyon Sistemi (Final Sürüm + Kayıt Ol / Çoklu Admin)
 * ==========================================================================
 */

date_default_timezone_set('Europe/Istanbul');

/**
 * Vercel sunucusuz (serverless) çalıştığı için PHP'nin dosya tabanlı oturumları
 * istekler arasında korunmaz. Oturum verisi bu yüzden sıkıştırılıp AES-256-GCM ile
 * şifrelenerek (ve kurcalamaya karşı doğrulanarak) tarayıcı çerezlerinde saklanır.
 */
final class CerezOturumYoneticisi implements SessionHandlerInterface, SessionIdInterface, SessionUpdateTimestampHandlerInterface
{
    private const ONEK = 'ess_oturum_';
    private const PARCA_BOYUTU = 3800;
    private const MAKS_PARCA = 6;

    private string $anahtar;
    private string $okunanVeri = '';

    public function __construct(string $gizliAnahtar)
    {
        $this->anahtar = hash('sha256', $gizliAnahtar, true);
    }

    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }
    public function gc(int $max_lifetime): int|false { return 0; }
    public function create_sid(): string { return bin2hex(random_bytes(16)); }
    public function validateId(string $id): bool { return true; }
    public function updateTimestamp(string $id, string $data): bool { return true; }

    public function read(string $id): string|false
    {
        $paket = '';
        for ($i = 0; $i < self::MAKS_PARCA && isset($_COOKIE[self::ONEK . $i]); $i++) {
            $paket .= $_COOKIE[self::ONEK . $i];
        }
        $this->okunanVeri = $this->coz($paket);
        return $this->okunanVeri;
    }

    public function write(string $id, string $data): bool
    {
        if ($data === $this->okunanVeri) {
            return true;
        }
        $parcalar = str_split($this->sifrele($data), self::PARCA_BOYUTU);
        if (count($parcalar) > self::MAKS_PARCA) {
            error_log('ESS: oturum verisi çerez sınırını aştı, kaydedilmedi.');
            return false;
        }
        foreach ($parcalar as $i => $parca) {
            $this->cerezYaz(self::ONEK . $i, $parca);
        }
        $this->fazlaParcalariSil(count($parcalar));
        return true;
    }

    public function destroy(string $id): bool
    {
        $this->fazlaParcalariSil(0);
        return true;
    }

    private function sifrele(string $veri): string
    {
        $iv = random_bytes(12);
        $etiket = '';
        $sifreli = openssl_encrypt(gzdeflate($veri, 9), 'aes-256-gcm', $this->anahtar, OPENSSL_RAW_DATA, $iv, $etiket);
        return rtrim(strtr(base64_encode($iv . $etiket . $sifreli), '+/', '-_'), '=');
    }

    private function coz(string $paket): string
    {
        if ($paket === '') {
            return '';
        }
        $ham = base64_decode(strtr($paket, '-_', '+/'), true);
        if ($ham === false || strlen($ham) < 29) {
            return '';
        }
        $acik = openssl_decrypt(substr($ham, 28), 'aes-256-gcm', $this->anahtar, OPENSSL_RAW_DATA, substr($ham, 0, 12), substr($ham, 12, 16));
        if ($acik === false) {
            return '';
        }
        $veri = @gzinflate($acik);
        return $veri === false ? '' : $veri;
    }

    private function fazlaParcalariSil(int $baslangic): void
    {
        for ($i = $baslangic; $i < self::MAKS_PARCA; $i++) {
            if (isset($_COOKIE[self::ONEK . $i])) {
                $this->cerezYaz(self::ONEK . $i, '', time() - 3600);
            }
        }
    }

    private function cerezYaz(string $ad, string $deger, int $bitis = 0): void
    {
        $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        setcookie($ad, $deger, [
            'expires' => $bitis,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}

$oturum_gizli_anahtar = getenv('SESSION_SECRET') ?: ($_ENV['SESSION_SECRET'] ?? ($_SERVER['SESSION_SECRET'] ?? ''));
if (strlen($oturum_gizli_anahtar) < 32) {
    http_response_code(500);
    exit('Sunucu yapılandırması eksik: SESSION_SECRET ortam değişkeni tanımlanmalıdır.');
}

ob_start();
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('session.use_cookies', '0');
ini_set('session.use_trans_sid', '0');
session_set_save_handler(new CerezOturumYoneticisi($oturum_gizli_anahtar), false);
register_shutdown_function(static function (): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
});

session_start();


if (!isset($_SESSION['oturum_acik'])) { $_SESSION['oturum_acik'] = false; }
if (!isset($_SESSION['aktif_kullanici'])) { $_SESSION['aktif_kullanici'] = ''; }

// 1. KULLANICI HAVUZU (Varsayılan olarak admin ve birkaç örnek kullanıcı tanımlı)
if (!isset($_SESSION['kullanicilar'])) {
    $_SESSION['kullanicilar'] = [
        ["kadi" => "admin", "sifre" => "1234", "adsoyad" => "Sistem Yöneticisi"],
        ["kadi" => "eczaci", "sifre" => "5678", "adsoyad" => "Uzman Eczacı"]
    ];
}

$kategoriler = ["Ağrı Kesici", "Antibiyotik", "Şurup / Soğuk Algınlığı", "Vitamin & Takviye", "Kardiyoloji & Tansiyon", "Dermatoloji & Kremler", "Mide & Sindirim"];
$tedarikciler = ["Merkez Ecza Deposu", "Selçuk Ecza Deposu", "Hedef Ecza Deposu", "Ankara Farma Depo", "Doğu Ecza"];
$recete_turleri = ["Normal Reçete", "Yeşil Reçete (Uyuşturucu/Psikotrop)", "Kırmızı Reçete (Narkotik)", "Mor Reçete (Biyolojik Ürün)"];

// Türkiye'de En Çok Satan ve En Bilindik 155+ Güncel İlaç/Krem Havuzu
if (!isset($_SESSION['stok_tablosu']) || count($_SESSION['stok_tablosu']) < 140) {
    $bilindik_ilaclar = [
        ["ad" => "Parol 500 mg Tablet", "kat" => "Ağrı Kesici"],
        ["ad" => "Arveles 25 mg Film Tablet", "kat" => "Ağrı Kesici"],
        ["ad" => "Majezik 100 mg Tablet", "kat" => "Ağrı Kesici"],
        ["ad" => "Dolorex 50 mg Draje", "kat" => "Ağrı Kesici"],
        ["ad" => "Coraspin 100 mg Tablet", "kat" => "Ağrı Kesici"],
        ["ad" => "Apranax Fort 550 mg", "kat" => "Ağrı Kesici"],
        ["ad" => "Voltaren Emulgel %1", "kat" => "Ağrı Kesici"],
        ["ad" => "Amoklavin BID 1000 mg", "kat" => "Antibiyotik"],
        ["ad" => "Augmentin BID 1000 mg", "kat" => "Antibiyotik"],
        ["ad" => "Klamoks BID 1000 mg", "kat" => "Antibiyotik"],
        ["ad" => "Cipro 500 mg Tablet", "kat" => "Antibiyotik"],
        ["ad" => "Macrol 500 mg Tablet", "kat" => "Antibiyotik"],
        ["ad" => "Aferin Forte Tablet", "kat" => "Şurup / Soğuk Algınlığı"],
        ["ad" => "Tylolhot Poşet Granül", "kat" => "Şurup / Soğuk Algınlığı"],
        ["ad" => "Ibucold C Tablet", "kat" => "Şurup / Soğuk Algınlığı"],
        ["ad" => "Dolven Pediyatrik Şurup", "kat" => "Şurup / Soğuk Algınlığı"],
        ["ad" => "Benical Cold Tablet", "kat" => "Şurup / Soğuk Algınlığı"],
        ["ad" => "Nexium 40 mg Tablet", "kat" => "Mide & Sindirim"],
        ["ad" => "Lansor 30 mg Kapsül", "kat" => "Mide & Sindirim"],
        ["ad" => "Gaviscon Double Action Şurup", "kat" => "Mide & Sindirim"],
        ["ad" => "Rennie Çiğneme Tableti", "kat" => "Mide & Sindirim"],
        ["ad" => "Metpamid 10 mg Tablet", "kat" => "Mide & Sindirim"],
        ["ad" => "Bepanthol Merhem 30 gr", "kat" => "Dermatoloji & Kremler"],
        ["ad" => "Travocort Krem 15 gr", "kat" => "Dermatoloji & Kremler"],
        ["ad" => "Madecassol Merhem 40 gr", "kat" => "Dermatoloji & Kremler"],
        ["ad" => "Fucidin %2 Krem 20 gr", "kat" => "Dermatoloji & Kremler"],
        ["ad" => "Hametan Merhem 30 gr", "kat" => "Dermatoloji & Kremler"],
        ["ad" => "Stilex Jel 30 gr", "kat" => "Dermatoloji & Kremler"],
        ["ad" => "Terramycin Göz Merhemi", "kat" => "Dermatoloji & Kremler"],
        ["ad" => "Dermovate %0.05 Krem", "kat" => "Dermatoloji & Kremler"],
        ["ad" => "Beloc Zok 50 mg Tablet", "kat" => "Kardiyoloji & Tansiyon"],
        ["ad" => "Glifor 1000 mg Tablet", "kat" => "Kardiyoloji & Tansiyon"],
        ["ad" => "Euthyrox 50 mcg Tablet", "kat" => "Kardiyoloji & Tansiyon"],
        ["ad" => "Bemiks C Film Tablet", "kat" => "Vitamin & Takviye"],
        ["ad" => "Supradyn Energy Tablet", "kat" => "Vitamin & Takviye"],
        ["ad" => "Ocean D3 K2 Damla", "kat" => "Vitamin & Takviye"]
    ];
    
    $_SESSION['stok_tablosu'] = [];
    $_SESSION['islem_loglari'] = [];
    $id_sayac = 1;
    
    for ($i = 1; $i <= 155; $i++) {
        $secilen = $bilindik_ilaclar[($i - 1) % count($bilindik_ilaclar)];
        $rastgele_ad = $secilen['ad'] . " (" . rand(1, 3) . ". Kutu)";
        $rastgele_kat = $secilen['kat'];
        $rastgele_ted = $tedarikciler[array_rand($tedarikciler)];
        $rastgele_adet = rand(4, 180);
        $rastgele_fiyat = rand(45, 680) + 0.50;
        
        if ($i % 15 == 0) {
            $rastgele_skt = "2025-05-10";
        } elseif ($i % 9 == 0) {
            $rastgele_skt = date("Y-m-d", strtotime("+5 days"));
        } else {
            $rastgele_skt = date("Y-m-d", strtotime("+" . rand(6, 36) . " months"));
        }

        $_SESSION['stok_tablosu'][] = [
            "id" => $id_sayac++,
            "barkod" => "8699514" . str_pad($i, 4, "0", STR_PAD_LEFT),
            "ad" => $rastgele_ad,
            "kategori" => $rastgele_kat,
            "tedarikci" => $rastgele_ted,
            "adet" => $rastgele_adet,
            "fiyat" => $rastgele_fiyat,
            "skt" => $rastgele_skt
        ];
    }
}

if (!isset($_SESSION['satis_tablosu'])) { $_SESSION['satis_tablosu'] = []; }
if (!isset($_SESSION['recete_tablosu'])) { $_SESSION['recete_tablosu'] = []; }
if (!isset($_SESSION['islem_loglari'])) { $_SESSION['islem_loglari'] = []; }

$mesaj = "";
$mesaj_turu = "success";

// Log Kayıt Yardımcı Fonksiyonu
function sistemLogEkle($islem_tipi, $detay) {
    array_unshift($_SESSION['islem_loglari'], [
        "tip" => $islem_tipi,
        "detay" => $detay,
        "zaman" => date("Y-m-d H:i:s")
    ]);
    $_SESSION['islem_loglari'] = array_slice($_SESSION['islem_loglari'], 0, 50);
}

// 1. GİRİŞ İŞLEMİ (Dinamik Kullanıcı Kontrolü)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['islem']) && $_POST['islem'] == 'giris_yap') {
    $kadi = trim($_POST['kadi']);
    $sifre = trim($_POST['sifre']);
    
    $giris_basarili = false;
    $aktif_kullanici_adi = "";

    foreach ($_SESSION['kullanicilar'] as $kullanici) {
        if ($kullanici['kadi'] === $kadi && $kullanici['sifre'] === $sifre) {
            $giris_basarili = true;
            $aktif_kullanici_adi = $kullanici['adsoyad'];
            break;
        }
    }
    
    if ($giris_basarili) {
        $_SESSION['oturum_acik'] = true;
        $_SESSION['aktif_kullanici'] = $aktif_kullanici_adi;
        $mesaj = "Sisteme başarıyla giriş yaptınız. Hoş geldiniz, " . $aktif_kullanici_adi . "!";
        sistemLogEkle("Oturum", "$aktif_kullanici_adi ($kadi) sisteme giriş yaptı.");
    } else {
        $mesaj = "Hatalı kullanıcı adı veya şifre!";
        $mesaj_turu = "error";
    }
}

// 2. KAYIT OLMA İŞLEMİ (Yeni Kullanıcı Ekleme)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['islem']) && $_POST['islem'] == 'kayit_ol') {
    $yeni_kadi = trim($_POST['yeni_kadi']);
    $yeni_sifre = trim($_POST['yeni_sifre']);
    $yeni_adsoyad = trim($_POST['yeni_adsoyad']);
    
    $kullanici_zaten_var = false;
    foreach ($_SESSION['kullanicilar'] as $k) {
        if ($k['kadi'] === $yeni_kadi) {
            $kullanici_zaten_var = true;
            break;
        }
    }
    
    if ($kullanici_zaten_var) {
        $mesaj = "Bu kullanıcı adı zaten sistemde kayıtlı! Lütfen başka bir kullanıcı adı seçin.";
        $mesaj_turu = "error";
    } elseif (!empty($yeni_kadi) && !empty($yeni_sifre) && !empty($yeni_adsoyad)) {
        $_SESSION['kullanicilar'][] = [
            "kadi" => htmlspecialchars($yeni_kadi),
            "sifre" => htmlspecialchars($yeni_sifre),
            "adsoyad" => htmlspecialchars($yeni_adsoyad)
        ];
        $mesaj = "Kayıt işlemi başarılı! Artık yeni kullanıcı bilgilerinizle giriş yapabilirsiniz.";
        sistemLogEkle("Kullanıcı", "Yeni kullanıcı kaydedildi: " . htmlspecialchars($yeni_adsoyad));
    } else {
        $mesaj = "Lütfen tüm alanları eksiksiz doldurun!";
        $mesaj_turu = "error";
    }
}

// Çıkış İşlemi
if (isset($_GET['cikis'])) {
    sistemLogEkle("Oturum", $_SESSION['aktif_kullanici'] . " oturumu kapattı.");
    $_SESSION['oturum_acik'] = false;
    $_SESSION['aktif_kullanici'] = '';
    header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
    exit();
}

// 3. STOK İKMAL İŞLEMİ
if (isset($_POST['islem']) && $_POST['islem'] == 'stok_artir' && $_SESSION['oturum_acik']) {
    $artir_id = (int)$_POST['ilac_id'];
    $eklenecek_adet = (int)$_POST['eklenen_adet'];
    
    foreach ($_SESSION['stok_tablosu'] as &$urun) {
        if ($urun['id'] == $artir_id) {
            $urun['adet'] += $eklenecek_adet;
            $mesaj = "<b>" . $urun['ad'] . "</b> ilacına " . $eklenecek_adet . " adet stok eklendi. Güncel Stok: " . $urun['adet'];
            sistemLogEkle("Stok İkmal", $urun['ad'] . " ürününe " . $eklenecek_adet . " adet eklendi.");
            break;
        }
    }
}

// 4. İLAÇ SİLME
if (isset($_GET['sil_id']) && $_SESSION['oturum_acik']) {
    $sil_id = (int)$_GET['sil_id'];
    foreach ($_SESSION['stok_tablosu'] as $key => $urun) {
        if ($urun['id'] == $sil_id) {
            sistemLogEkle("Ürün Silme", $urun['ad'] . " ID:" . $urun['id'] . " sistemden silindi.");
            unset($_SESSION['stok_tablosu'][$key]);
            $_SESSION['stok_tablosu'] = array_values($_SESSION['stok_tablosu']);
            $mesaj = "Ürün kaydı sistemden silindi.";
            break;
        }
    }
}

// 5. SATIŞ İPTALİ & İADE
if (isset($_GET['satis_sil_key']) && $_SESSION['oturum_acik']) {
    $satis_key = (int)$_GET['satis_sil_key'];
    if (isset($_SESSION['satis_tablosu'][$satis_key])) {
        $silinen_satis = $_SESSION['satis_tablosu'][$satis_key];
        foreach ($_SESSION['stok_tablosu'] as &$urun) {
            if ($urun['ad'] == $silinen_satis['ilac']) {
                $urun['adet'] += $silinen_satis['adet'];
                break;
            }
        }
        sistemLogEkle("Satış İptali", $silinen_satis['ilac'] . " satış iptal edilerek stoğa iade edildi.");
        unset($_SESSION['satis_tablosu'][$satis_key]);
        $_SESSION['satis_tablosu'] = array_values($_SESSION['satis_tablosu']);
        $mesaj = "Satış iptal edildi ve stok iade edildi.";
    }
}

// 6. REÇETE SİLME
if (isset($_GET['recete_sil_key']) && $_SESSION['oturum_acik']) {
    $recete_key = (int)$_GET['recete_sil_key'];
    if (isset($_SESSION['recete_tablosu'][$recete_key])) {
        sistemLogEkle("Reçete Silme", "TC: " . $_SESSION['recete_tablosu'][$recete_key]['tc'] . " reçetesi silindi.");
        unset($_SESSION['recete_tablosu'][$recete_key]);
        $_SESSION['recete_tablosu'] = array_values($_SESSION['recete_tablosu']);
        $mesaj = "Reçete kaydı silindi.";
    }
}

// 7. İLAÇ EKLEME
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['islem']) && $_POST['islem'] == 'ilac_ekle' && $_SESSION['oturum_acik']) {
    $yeni_ilac = [
        "id" => count($_SESSION['stok_tablosu']) + 1,
        "barkod" => htmlspecialchars($_POST['barkod']),
        "ad" => htmlspecialchars($_POST['ilac_adi']),
        "kategori" => htmlspecialchars($_POST['kategori']),
        "tedarikci" => htmlspecialchars($_POST['tedarikci']),
        "adet" => (int)$_POST['stok_miktari'],
        "fiyat" => (float)$_POST['fiyat'],
        "skt" => htmlspecialchars($_POST['skt'])
    ];
    array_unshift($_SESSION['stok_tablosu'], $yeni_ilac);
    sistemLogEkle("Yeni Ürün", $yeni_ilac['ad'] . " sisteme eklendi.");
    $mesaj = "Yeni ürün başarıyla eklendi.";
}

// 8. SATIŞ İŞLEMİ
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['islem']) && $_POST['islem'] == 'ilac_satis' && $_SESSION['oturum_acik']) {
    $secilen_id = isset($_POST['ilac_id']) ? (int)$_POST['ilac_id'] : 0;
    $hizli_barkod = trim($_POST['hizli_barkod'] ?? '');
    $satis_adedi = (int)$_POST['satis_adedi'];
    
    if (!empty($hizli_barkod)) {
        foreach ($_SESSION['stok_tablosu'] as $u) {
            if ($u['barkod'] == $hizli_barkod) {
                $secilen_id = $u['id'];
                break;
            }
        }
    }
    
    $bulundu = false;
    foreach ($_SESSION['stok_tablosu'] as &$urun) {
        if ($urun['id'] == $secilen_id) {
            $bulundu = true;
            if ($urun['adet'] >= $satis_adedi) {
                $urun['adet'] -= $satis_adedi;
                $_SESSION['satis_tablosu'][] = [
                    "ilac" => $urun['ad'],
                    "adet" => $satis_adedi,
                    "tutar" => $satis_adedi * $urun['fiyat'],
                    "tarih" => date("Y-m-d H:i")
                ];
                sistemLogEkle("POS Satış", $urun['ad'] . " ürününden " . $satis_adedi . " adet satıldı.");
                $mesaj = "Satış onaylandı, stok güncellendi.";
            } else {
                $mesaj = "Yetersiz stok! Mevcut stok: " . $urun['adet'];
                $mesaj_turu = "error";
            }
            break;
        }
    }
    if (!$bulundu && !empty($hizli_barkod)) {
        $mesaj = "Girilen barkod numarasına ait ürün bulunamadı!";
        $mesaj_turu = "error";
    }
}

// 9. REÇETE İŞLEMLERİ
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['islem']) && $_POST['islem'] == 'recete_giris' && $_SESSION['oturum_acik']) {
    $_SESSION['recete_tablosu'][] = [
        "tc" => htmlspecialchars($_POST['tc_no']),
        "hasta" => htmlspecialchars($_POST['hasta_adi']),
        "tur" => htmlspecialchars($_POST['recete_turu']),
        "ilac" => htmlspecialchars($_POST['recete_ilac']),
        "tarih" => date("Y-m-d H:i")
    ];
    sistemLogEkle("Reçete İşlemi", "Hasta: " . htmlspecialchars($_POST['hasta_adi']) . " için reçete işlendi.");
    $mesaj = "Reçete işlendi ve onaylandı.";
}

// Grafik Verileri
$grafik_etiketler = [];
$grafik_veriler = [];
foreach ($kategoriler as $kat) {
    $sayi = 0;
    foreach ($_SESSION['stok_tablosu'] as $u) {
        if ($u['kategori'] == $kat) $sayi++;
    }
    $grafik_etiketler[] = $kat;
    $grafik_veriler[] = $sayi;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ESS - Eczane Stok Otomasyon Sistemi</title>
    
    <!-- Google Fonts & FontAwesome & Chart.js -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        :root {
            --bg-body: #f0fdf4;
            --bg-card: #ffffff;
            --bg-subtle: #f8fafc;
            --text-main: #0f172a;
            --text-muted: #475569;
            --border-color: #cbd5e1;
            --primary: #047857;
            --primary-light: #d1fae5;
            --accent: #d97706;
            --danger: #dc2626;
            --danger-light: #fee2e2;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Inter', sans-serif;
            transition: all 0.2s ease;
        }

        body {
            background-color: var(--bg-body);
            background-image: radial-gradient(#10b981 0.6px, transparent 0.6px);
            background-size: 24px 24px;
            color: var(--text-main);
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            line-height: 1.6;
            font-size: 1.05rem;
        }

        .login-body {
            background: linear-gradient(rgba(4, 120, 87, 0.65), rgba(15, 23, 42, 0.75)), 
                        url('https://images.unsplash.com/photo-1584308666744-24d5c474f2ae?q=80&w=1920&auto=format&fit=crop') no-repeat center center fixed;
            background-size: cover;
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 1rem;
        }

        .site-header {
            background: linear-gradient(135deg, #065f46, #047857);
            color: #fff;
            padding: 1.15rem 2.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .logo-container {
            display: flex;
            align-items: center;
            gap: 1.2rem;
        }

        .custom-logo {
            width: 54px;
            height: 54px;
            background: #ffffff;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 10px rgba(0,0,0,0.15);
        }

        .custom-logo i {
            color: var(--primary);
            font-size: 1.85rem;
        }

        .logo-text h1 {
            font-size: 1.45rem;
            font-weight: 800;
            letter-spacing: 0.5px;
        }

        .main-container {
            max-width: 1300px;
            width: 100%;
            margin: 2rem auto;
            padding: 0 1.25rem;
            flex: 1;
        }

        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 1.35rem;
            margin-bottom: 2rem;
        }

        .kpi-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 14px;
            padding: 1.4rem;
            box-shadow: 0 2px 5px rgba(0,0,0,0.04);
            display: flex;
            align-items: center;
            gap: 1.1rem;
            cursor: pointer;
        }

        .kpi-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 16px rgba(0,0,0,0.08);
            border-color: var(--primary);
        }

        .kpi-icon {
            width: 56px;
            height: 56px;
            border-radius: 12px;
            background: var(--primary-light);
            color: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.45rem;
        }

        .kpi-info span {
            font-size: 0.88rem;
            color: var(--text-muted);
            text-transform: uppercase;
            font-weight: 700;
        }

        .kpi-info h3 {
            font-size: 1.85rem;
            font-weight: 800;
            color: var(--text-main);
        }

        .analytics-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 14px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1.5rem;
        }

        .tab-menu {
            display: flex;
            gap: 0.6rem;
            margin-bottom: 1.75rem;
            border-bottom: 2px solid var(--border-color);
            padding-bottom: 0.5rem;
            overflow-x: auto;
        }

        .tab-btn {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            padding: 0.95rem 1.5rem;
            border-radius: 10px;
            font-weight: 700;
            font-size: 1.05rem;
            color: var(--text-muted);
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 0.6rem;
            white-space: nowrap;
        }

        .tab-btn:hover {
            border-color: var(--primary);
            color: var(--primary);
        }

        .tab-btn.active {
            background: var(--primary);
            color: #fff;
            border-color: var(--primary);
            box-shadow: 0 3px 6px rgba(4, 120, 87, 0.25);
        }

        .tab-panel {
            display: none;
        }

        .tab-panel.active {
            display: block;
            animation: fadeIn 0.3s ease-in-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(4px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .content-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 14px;
            padding: 2.2rem;
            margin-bottom: 1.75rem;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);
        }

        .content-card__title {
            font-size: 1.35rem;
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 1.5rem;
            border-left: 5px solid var(--primary);
            padding-left: 0.85rem;
            display: flex;
            align-items: center;
            gap: 0.6rem;
        }

        .grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.75rem;
        }

        @media (max-width: 768px) {
            .grid-2 { grid-template-columns: 1fr; }
        }

        .form-group {
            margin-bottom: 1.45rem;
        }

        .form-group label {
            display: block;
            font-size: 1.02rem;
            font-weight: 700;
            margin-bottom: 0.55rem;
            color: var(--text-main);
        }

        .form-control {
            width: 100%;
            padding: 0.9rem 1rem;
            border: 1.5px solid var(--border-color);
            border-radius: 9px;
            font-size: 1.1rem;
            background: var(--bg-subtle);
            color: var(--text-main);
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(4, 120, 87, 0.15);
        }

        .btn-primary {
            background: var(--primary);
            color: #fff;
            border: none;
            padding: 0.95rem 1.8rem;
            border-radius: 9px;
            font-weight: 700;
            font-size: 1.1rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            text-decoration: none;
        }

        .btn-primary:hover { background: #065f46; }
        .btn-danger { background: var(--danger); }
        .btn-danger:hover { background: #b91c1c; }

        .btn-action-add {
            background: #d1fae5;
            color: #047857;
            border: 1px solid #a7f3d0;
            padding: 0.45rem 0.85rem;
            border-radius: 7px;
            font-size: 0.92rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
        }
        .btn-action-add:hover { background: #047857; color: #fff; }

        .btn-action-delete {
            background: #fee2e2;
            color: #dc2626;
            border: 1px solid #fecaca;
            padding: 0.45rem 0.85rem;
            border-radius: 7px;
            font-size: 0.92rem;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
        }
        .btn-action-delete:hover { background: #dc2626; color: #fff; }

        .alert-box {
            padding: 1.2rem 1.4rem;
            border-radius: 10px;
            margin-bottom: 1.75rem;
            font-size: 1.1rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.85rem;
        }
        .alert-box--success { background: var(--primary-light); color: var(--primary); border: 1.5px solid #a7f3d0; }
        .alert-box--error { background: var(--danger-light); color: var(--danger); border: 1.5px solid #fecaca; }

        .search-bar {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 1.02rem;
        }

        .data-table th, .data-table td {
            border: 1px solid var(--border-color);
            padding: 1rem 1.1rem;
            text-align: left;
        }

        .data-table th {
            background-color: var(--bg-subtle);
            color: var(--text-main);
            font-weight: 800;
            font-size: 1.05rem;
        }

        .highlight-danger {
            background-color: var(--danger-light) !important;
            color: var(--danger);
            font-weight: bold;
        }

        .health-footer {
            margin-top: 1.85rem;
            font-size: 1.1rem;
            font-weight: 700;
            color: var(--primary);
            text-align: center;
            letter-spacing: 0.5px;
        }

        /* Giriş Sekme Seçimleri (Giriş / Kayıt Ol Geçişi) */
        .auth-tabs {
            display: flex;
            gap: 0.5rem;
            background: #e2e8f0;
            padding: 5px;
            border-radius: 10px;
            margin-bottom: 1.5rem;
        }
        .auth-tab-btn {
            flex: 1;
            padding: 0.7rem;
            border: none;
            background: transparent;
            font-weight: 700;
            font-size: 1rem;
            color: var(--text-muted);
            cursor: pointer;
            border-radius: 8px;
        }
        .auth-tab-btn.active {
            background: #fff;
            color: var(--primary);
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .auth-form-panel {
            display: none;
        }
        .auth-form-panel.active {
            display: block;
        }
    
        /* ==========================================================
           ESS PREMIUM UI - SADECE GÖRSEL TASARIM
           Mevcut PHP işlemleri, HTML alanları, formlar ve JS korunur.
        ========================================================== */

        :root {
            --ess-ink: #18372d;
            --ess-muted: #6b8178;
            --ess-green: #087653;
            --ess-green-dark: #064e3b;
            --ess-mint: #e9f7ef;
            --ess-line: rgba(20, 78, 58, .10);
            --ess-shadow: 0 18px 50px rgba(20, 55, 42, .075);
        }

        html { scroll-behavior: smooth; }
        body:not(.login-body) {
            position: relative;
            isolation: isolate;
            overflow-x: hidden;
            color: var(--ess-ink);
            background:
                radial-gradient(ellipse at 7% 4%, rgba(16,185,129,.15), transparent 29rem),
                radial-gradient(ellipse at 94% 13%, rgba(45,140,123,.12), transparent 31rem),
                radial-gradient(ellipse at 50% 100%, rgba(207,232,218,.55), transparent 38rem),
                linear-gradient(135deg, #f7faf8 0%, #edf5f0 48%, #f8fbf9 100%);
            background-attachment: fixed;
        }
        body:not(.login-body)::before,
        body:not(.login-body)::after {
            content: "";
            position: fixed;
            z-index: -1;
            pointer-events: none;
            border-radius: 50%;
            filter: blur(2px);
        }
        body:not(.login-body)::before {
            width: 390px; height: 390px;
            top: 18%; right: -230px;
            border: 1px solid rgba(8,118,83,.10);
            box-shadow: 0 0 0 35px rgba(8,118,83,.025), 0 0 0 75px rgba(8,118,83,.018);
            animation: essFloat 16s ease-in-out infinite alternate;
        }
        body:not(.login-body)::after {
            width: 300px; height: 300px;
            left: -210px; bottom: 5%;
            background: radial-gradient(circle, rgba(16,185,129,.09), transparent 68%);
            animation: essFloat 19s ease-in-out infinite alternate-reverse;
        }
        @keyframes essFloat {
            from { transform: translate3d(0, -12px, 0) rotate(0deg); }
            to { transform: translate3d(0, 24px, 0) rotate(14deg); }
        }

        .site-header {
            position: relative;
            z-index: 30;
            min-height: 86px;
            padding: 1rem clamp(1rem, 4vw, 3.8rem);
            background: linear-gradient(112deg, #073f32 0%, #087653 52%, #0c766c 100%);
            box-shadow: 0 12px 35px rgba(5, 55, 41, .20);
            border-bottom: 1px solid rgba(255,255,255,.18);
        }
        .site-header::after {
            content: "";
            position: absolute;
            inset: 0;
            pointer-events: none;
            opacity: .22;
            background: linear-gradient(105deg, transparent 20%, rgba(255,255,255,.12) 48%, transparent 72%);
            background-size: 220% 100%;
            animation: essShimmer 11s linear infinite;
        }
        @keyframes essShimmer { to { background-position: -220% 0; } }
        .logo-container { gap: 1rem; }
        .custom-logo {
            width: 52px; height: 52px;
            border-radius: 16px;
            background: rgba(255,255,255,.97);
            box-shadow: 0 8px 20px rgba(0,0,0,.16), inset 0 1px 0 #fff;
        }
        .custom-logo i { color: #087653; }
        .logo-text h1 {
            font-size: clamp(1rem, 1.8vw, 1.4rem);
            letter-spacing: -.35px;
        }
        .site-header .btn-primary {
            border: 1px solid rgba(255,255,255,.2);
            box-shadow: 0 7px 18px rgba(0,0,0,.13);
        }

        .main-container {
            width: min(1500px, calc(100% - 48px));
            max-width: 1500px;
            margin: 2rem auto 4rem;
            padding: 0;
            position: relative;
            z-index: 1;
        }

        .kpi-grid {
            gap: 1.15rem;
            margin: 0 0 1.45rem;
        }
        .kpi-card {
            position: relative;
            overflow: hidden;
            min-height: 136px;
            padding: 1.35rem 1.45rem;
            border: 1px solid rgba(18,91,66,.09);
            border-radius: 21px;
            background: linear-gradient(145deg, rgba(255,255,255,.98), rgba(248,253,250,.94));
            box-shadow: 0 8px 26px rgba(20,55,42,.055);
            transition: transform .32s cubic-bezier(.2,.8,.2,1), box-shadow .32s ease, border-color .32s ease;
        }
        .kpi-card::before {
            content: "";
            position: absolute;
            width: 150px; height: 150px;
            top: -78px; right: -58px;
            border-radius: 50%;
            background: linear-gradient(135deg, rgba(16,185,129,.13), rgba(8,118,83,.025));
            transition: transform .45s ease;
        }
        .kpi-card:hover {
            transform: translateY(-6px);
            border-color: rgba(8,118,83,.22);
            box-shadow: 0 18px 38px rgba(20,75,54,.12);
        }
        .kpi-card:hover::before { transform: scale(1.55); }
        .kpi-icon {
            width: 54px; height: 54px;
            border-radius: 17px;
            box-shadow: 0 7px 17px rgba(20,55,42,.09);
        }
        .kpi-info span {
            color: #71877d;
            font-size: .82rem;
            font-weight: 750;
            letter-spacing: .35px;
            text-transform: uppercase;
        }
        .kpi-info h3 {
            margin-top: .22rem;
            color: #173f31;
            font-size: clamp(1.65rem, 2.5vw, 2.15rem);
            letter-spacing: -.8px;
        }

        .analytics-card {
            position: relative;
            overflow: hidden;
            min-height: 180px;
            gap: 1.5rem;
            padding: 1.45rem 1.8rem;
            margin-bottom: 1.5rem;
            border: 1px solid rgba(18,91,66,.09);
            border-radius: 22px;
            background: linear-gradient(115deg, rgba(255,255,255,.98), rgba(240,250,245,.94));
            box-shadow: var(--ess-shadow);
        }
        .analytics-card::after {
            content: "";
            position: absolute;
            width: 230px; height: 230px;
            right: -100px; top: -145px;
            border-radius: 50%;
            border: 1px solid rgba(8,118,83,.10);
            box-shadow: 0 0 0 22px rgba(8,118,83,.025), 0 0 0 48px rgba(8,118,83,.018);
            pointer-events: none;
        }
        .analytics-card h3 { color: #0b674b !important; }

        .tab-menu {
            position: sticky;
            top: 10px;
            z-index: 25;
            display: flex;
            flex-wrap: nowrap;
            gap: .4rem;
            overflow-x: auto;
            padding: .55rem;
            margin: 1.6rem 0 1.25rem;
            border: 1px solid rgba(15,83,61,.10);
            border-radius: 18px;
            background: rgba(255,255,255,.86);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            box-shadow: 0 12px 30px rgba(20,55,42,.09);
            scrollbar-width: thin;
            scrollbar-color: #b7d7c6 transparent;
        }
        .tab-btn {
            flex: 0 0 auto;
            min-height: 46px;
            padding: .75rem 1.05rem;
            border: 0;
            border-radius: 12px;
            background: transparent;
            color: #62796f;
            font-size: .88rem;
            font-weight: 750;
            white-space: nowrap;
            transition: color .22s ease, background .22s ease, transform .22s ease, box-shadow .22s ease;
        }
        .tab-btn:hover:not(.active) {
            color: #075b43;
            background: #eaf6ef;
            transform: translateY(-1px);
        }
        .tab-btn.active {
            color: #fff;
            background: linear-gradient(115deg, #087653, #0d8272);
            box-shadow: 0 7px 18px rgba(8,118,83,.22);
        }

        .tab-panel { animation: essPanelIn .36s ease both; }
        @keyframes essPanelIn {
            from { opacity: 0; transform: translateY(12px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .content-card {
            position: relative;
            padding: clamp(1.1rem, 2.2vw, 2rem);
            border: 1px solid rgba(18,91,66,.09);
            border-radius: 22px;
            background: rgba(255,255,255,.96);
            box-shadow: var(--ess-shadow);
            backdrop-filter: blur(10px);
        }
        .content-card__title {
            display: flex;
            align-items: center;
            gap: .75rem;
            color: #174b39;
            font-size: clamp(1.08rem, 1.5vw, 1.3rem);
            letter-spacing: -.35px;
        }
        .content-card__title i {
            width: 39px; height: 39px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 39px;
            border-radius: 13px;
            color: #087653;
            background: linear-gradient(145deg, #e4f6eb, #f3fbf6);
        }

        /* Tablo alanları: sade, kart görünümünde ve satır geçişli */
        .content-card > div[style*="overflow-x: auto"],
        .content-card > div[style*="overflow-x:auto"] {
            overflow: auto;
            border: 1px solid #e5eee8;
            border-radius: 16px;
            background: #fff;
            box-shadow: 0 5px 18px rgba(22,64,47,.035);
            scrollbar-color: #b6d5c5 #f5f8f6;
            scrollbar-width: thin;
        }
        .data-table {
            width: 100%;
            border-collapse: separate !important;
            border-spacing: 0 !important;
            font-size: .9rem;
            color: #425b50;
        }
        .data-table thead th {
            position: sticky;
            top: 0;
            z-index: 3;
            padding: .95rem .85rem;
            border: 0 !important;
            border-bottom: 1px solid #dce9e1 !important;
            background: linear-gradient(180deg, #f2f8f4, #eaf4ee) !important;
            color: #315d49 !important;
            font-size: .75rem !important;
            font-weight: 850;
            letter-spacing: .5px;
            text-transform: uppercase;
            white-space: nowrap;
        }
        .data-table thead th:first-child { border-radius: 0; }
        .data-table tbody tr {
            animation: essRowIn .42s ease both;
            transition: transform .22s ease, filter .22s ease;
        }
        @keyframes essRowIn {
            from { opacity: 0; transform: translateY(7px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .data-table tbody tr:nth-child(even) td { background: #fbfdfc; }
        .data-table tbody td {
            padding: .88rem .85rem;
            border: 0 !important;
            border-bottom: 1px solid #edf2ef !important;
            background: #fff;
            vertical-align: middle;
            transition: background .2s ease, color .2s ease;
        }
        .data-table tbody tr:hover {
            transform: translateX(2px);
            filter: drop-shadow(0 5px 7px rgba(16,80,55,.07));
        }
        .data-table tbody tr:hover td { background: #eff9f3 !important; }
        .data-table tbody tr:last-child td { border-bottom: 0 !important; }
        .data-table tbody td strong,
        .data-table tbody td b { color: #234b39; }
        .data-table tbody tr.highlight-danger td {
            background: #fff4f2 !important;
            color: #a53d36;
        }
        .data-table tbody tr.highlight-danger:hover td { background: #ffe9e6 !important; }
        .data-table .btn-action-add,
        .data-table .btn-action-delete {
            border-radius: 9px;
            padding: .52rem .72rem;
            font-size: .78rem;
            font-weight: 750;
            white-space: nowrap;
            transition: transform .2s ease, box-shadow .2s ease, filter .2s ease;
        }
        .data-table .btn-action-add:hover,
        .data-table .btn-action-delete:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 13px rgba(20,55,42,.13);
            filter: saturate(1.08);
        }

        .search-bar { gap: .75rem; }
        .form-control {
            min-height: 46px;
            border: 1px solid #dce8e1;
            border-radius: 12px;
            background: #fbfdfc;
            color: #203d31;
            transition: border-color .2s ease, box-shadow .2s ease, background .2s ease;
        }
        .form-control:focus {
            border-color: #10a579;
            background: #fff;
            box-shadow: 0 0 0 4px rgba(16,185,129,.10);
            outline: none;
        }
        .btn-primary {
            border-radius: 11px;
            font-weight: 750;
            transition: transform .22s ease, box-shadow .22s ease, filter .22s ease;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 9px 20px rgba(8,118,83,.17);
            filter: brightness(1.035);
        }
        .alert-box {
            border-radius: 14px;
            box-shadow: 0 8px 22px rgba(20,55,42,.06);
            animation: essPanelIn .3s ease both;
        }

        .auth-tabs {
            border-radius: 13px;
            background: #edf4ef;
            padding: 5px;
        }
        .auth-tab-btn { border-radius: 10px; }
        .auth-tab-btn.active { box-shadow: 0 5px 14px rgba(20,55,42,.09); }

        @media (max-width: 950px) {
            .main-container { width: calc(100% - 30px); margin-top: 1.35rem; }
            .tab-menu { top: 6px; }
            .analytics-card { align-items: flex-start; flex-direction: column; }
            .analytics-card > div:last-child { width: min(100%, 360px) !important; margin: 0 auto; }
            .data-table { min-width: 780px; }
        }
        @media (max-width: 620px) {
            .site-header { padding: 1rem; align-items: flex-start; flex-direction: column; gap: .85rem; }
            .site-header > div:last-child { width: 100%; justify-content: space-between; }
            .main-container { width: calc(100% - 18px); margin-top: 1rem; }
            .kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .7rem; }
            .kpi-card { min-height: 108px; padding: .9rem; gap: .65rem; border-radius: 16px; }
            .kpi-icon { width: 42px; height: 42px; border-radius: 13px; }
            .kpi-info span { font-size: .68rem; }
            .kpi-info h3 { font-size: 1.55rem; }
            .content-card { padding: .95rem; border-radius: 17px; }
            .tab-menu { border-radius: 14px; }
            .tab-btn { min-height: 42px; padding: .65rem .8rem; font-size: .8rem; }
            .analytics-card { padding: 1.1rem; border-radius: 17px; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                scroll-behavior: auto !important;
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: .01ms !important;
            }
        }

    </style>
</head>
<body class="<?php echo !$_SESSION['oturum_acik'] ? 'login-body' : ''; ?>">

    <?php if ($_SESSION['oturum_acik']): ?>
    <!-- Üst Header -->
    <header class="site-header">
        <div class="logo-container">
            <div class="custom-logo">
                <i class="fa-solid fa-staff-snake"></i>
            </div>
            <div class="logo-text">
                <h1>ESS - Eczane Stok Otomasyon Sistemi</h1>
            </div>
        </div>
        <div style="display: flex; align-items: center; gap: 1rem;">
            <span style="font-weight: 600; font-size: 0.95rem; background: rgba(255,255,255,0.15); padding: 0.4rem 0.8rem; border-radius: 8px;">
                <i class="fa-solid fa-user-shield"></i> <?php echo htmlspecialchars($_SESSION['aktif_kullanici']); ?>
            </span>
            <a href="?cikis=1" class="btn-primary btn-danger" style="padding: 0.65rem 1.25rem; font-size: 0.98rem; text-decoration: none;">
                <i class="fa-solid fa-right-from-bracket"></i> Oturumu Kapat
            </a>
        </div>
    </header>
    <?php endif; ?>

    <main class="main-container" style="<?php echo !$_SESSION['oturum_acik'] ? 'max-width: 520px; margin: auto; padding: 2rem 0;' : ''; ?>">

        <!-- Bildirim Mesajı -->
        <?php if (!empty($mesaj)): ?>
            <div class="alert-box <?php echo ($mesaj_turu == 'error') ? 'alert-box--error' : 'alert-box--success'; ?>">
                <i class="fa-solid fa-circle-info fa-lg"></i> <span><?php echo $mesaj; ?></span>
            </div>
        <?php endif; ?>

        <?php if (!$_SESSION['oturum_acik']): ?>
            <!-- GİRİŞ & KAYIT OL EKRANI -->
            <div class="content-card" style="background: rgba(255, 255, 255, 0.96); backdrop-filter: blur(16px); box-shadow: 0 25px 35px -5px rgba(0, 0, 0, 0.4); border: none; padding: 2.5rem 2.5rem; margin: auto;">
                <div style="text-align: center; margin-bottom: 1.5rem;">
                    <div style="width: 70px; height: 70px; background: var(--primary); color: #fff; border-radius: 20px; display: inline-flex; align-items: center; justify-content: center; font-size: 2.4rem; margin-bottom: 0.75rem; box-shadow: 0 10px 15px -3px rgba(4, 120, 87, 0.4);">
                        <i class="fa-solid fa-prescription-bottle-medical"></i>
                    </div>
                    <h2 style="color: var(--primary); font-size: 1.7rem; font-weight: 800; letter-spacing: 0.5px;">ESS Eczane Otomasyonu</h2>
                    <p style="font-size: 0.98rem; color: var(--text-muted); margin-top: 0.25rem; font-weight: 600;">Yönetim Paneli Giriş / Kayıt Ekranı</p>
                </div>

                <!-- Giriş / Kayıt Sekme Seçici Butonları -->
                <div class="auth-tabs">
                    <button type="button" id="btnAuthGiris" class="auth-tab-btn active" onclick="switchAuthTab('giris')">Giriş Yap</button>
                    <button type="button" id="btnAuthKayit" class="auth-tab-btn" onclick="switchAuthTab('kayit')">Kayıt Ol</button>
                </div>

                <!-- 1. GİRİŞ YAP FORMU -->
                <div id="panelGiris" class="auth-form-panel active">
                    <form method="POST" action="">
                        <input type="hidden" name="islem" value="giris_yap">
                        <div class="form-group">
                            <label>Kullanıcı Adı:</label>
                            <input type="text" name="kadi" class="form-control" required placeholder="Örn: admin veya eczaci">
                        </div>
                        <div class="form-group">
                            <label>Şifre:</label>
                            <input type="password" name="sifre" class="form-control" required placeholder="Şifreniz">
                        </div>
                        <button type="submit" class="btn-primary" style="width: 100%; justify-content: center; margin-top: 0.5rem; padding: 1.05rem; font-size: 1.1rem;">
                            <i class="fa-solid fa-right-to-bracket"></i> Sisteme Giriş Yap
                        </button>
                    </form>
                    <div style="margin-top: 1rem; font-size: 0.85rem; color: var(--text-muted); text-align: center;">
                        Örnek Girişler: <b>admin</b> / <b>1234</b> veya <b>eczaci</b> / <b>5678</b>
                    </div>
                </div>

                <!-- 2. KAYIT OL FORMU -->
                <div id="panelKayit" class="auth-form-panel">
                    <form method="POST" action="">
                        <input type="hidden" name="islem" value="kayit_ol">
                        <div class="form-group">
                            <label>Ad Soyad / Unvan:</label>
                            <input type="text" name="yeni_adsoyad" class="form-control" required placeholder="Örn: Uzman Eczacı Ahmet Yılmaz">
                        </div>
                        <div class="form-group">
                            <label>Yeni Kullanıcı Adı:</label>
                            <input type="text" name="yeni_kadi" class="form-control" required placeholder="Giriş için kullanılacak ad">
                        </div>
                        <div class="form-group">
                            <label>Şifre:</label>
                            <input type="password" name="yeni_sifre" class="form-control" required placeholder="Güvenli bir şifre belirleyin">
                        </div>
                        <button type="submit" class="btn-primary" style="background: var(--accent); width: 100%; justify-content: center; margin-top: 0.5rem; padding: 1.05rem; font-size: 1.1rem;">
                            <i class="fa-solid fa-user-plus"></i> Hesap Oluştur & Kayıt Ol
                        </button>
                    </form>
                </div>

                <div class="health-footer" style="margin-top: 1.5rem;">
                    <i class="fa-solid fa-heart-pulse"></i> Sağlıklı Günler Dileriz...
                </div>
            </div>

        <?php else: ?>
            <!-- YÖNETİCİ ÖZET KPI KARTLARI -->
            <?php 
                $toplam_urun = count($_SESSION['stok_tablosu']);
                $kritik_sayi = 0;
                $bugun = date("Y-m-d");
                foreach ($_SESSION['stok_tablosu'] as $s) {
                    if ($s['adet'] < 20 || $s['skt'] <= $bugun) $kritik_sayi++;
                }
                $toplam_satis = count($_SESSION['satis_tablosu']);
            ?>
            <div class="kpi-grid">
                <div class="kpi-card" onclick="openTabByName('tab-stok')">
                    <div class="kpi-icon"><i class="fa-solid fa-pills"></i></div>
                    <div class="kpi-info">
                        <span>Toplam Ürün Çeşidi</span>
                        <h3><?php echo $toplam_urun; ?></h3>
                    </div>
                </div>
                <div class="kpi-card" onclick="showCriticalOnly()">
                    <div class="kpi-icon" style="background: #fee2e2; color: var(--danger);"><i class="fa-solid fa-triangle-exclamation"></i></div>
                    <div class="kpi-info">
                        <span>Kritik / Riskli Ürün</span>
                        <h3 style="color: var(--danger);"><?php echo $kritik_sayi; ?></h3>
                    </div>
                </div>
                <div class="kpi-card" onclick="openTabByName('tab-satis')">
                    <div class="kpi-icon" style="background: #fef3c7; color: var(--accent);"><i class="fa-solid fa-cart-shopping"></i></div>
                    <div class="kpi-info">
                        <span>Toplam Satış İşlemi</span>
                        <h3><?php echo $toplam_satis; ?></h3>
                    </div>
                </div>
                <div class="kpi-card" onclick="openTabByName('tab-recete')">
                    <div class="kpi-icon" style="background: #e0e7ff; color: #4f46e5;"><i class="fa-solid fa-file-prescription"></i></div>
                    <div class="kpi-info">
                        <span>İşlenen Reçete</span>
                        <h3><?php echo count($_SESSION['recete_tablosu']); ?></h3>
                    </div>
                </div>
            </div>

            <!-- ANALİTİK GÖRSEL GRAFİK ALANI -->
            <div class="analytics-card">
                <div style="flex: 1; min-width: 260px;">
                    <h3 style="font-size: 1.25rem; font-weight: 800; color: var(--primary); margin-bottom: 0.5rem;">
                        <i class="fa-solid fa-chart-pie"></i> Güncel İlaç ve Krem Kategorileri Grafiği
                    </h3>
                </div>
                <div style="width: 300px; height: 150px; display: flex; justify-content: center;">
                    <canvas id="kategoriGrafik"></canvas>
                </div>
            </div>

            <!-- TAB MENÜ (SEKMELER) -->
            <div class="tab-menu">
                <button class="tab-btn active" id="btn-tab-stok" onclick="switchTab('tab-stok')">
                    <i class="fa-solid fa-boxes-stacked"></i> Stok Takibi & 155+ Ürün Listesi
                </button>
                <button class="tab-btn" id="btn-tab-ekle" onclick="switchTab('tab-ekle')">
                    <i class="fa-solid fa-circle-plus"></i> İlaç / Krem Ekle
                </button>
                <button class="tab-btn" id="btn-tab-satis" onclick="switchTab('tab-satis')">
                    <i class="fa-solid fa-cash-register"></i> Hızlı POS & İlaç Satış
                </button>
                <button class="tab-btn" id="btn-tab-recete" onclick="switchTab('tab-recete')">
                    <i class="fa-solid fa-file-prescription"></i> Reçete İşlemleri
                </button>
                <button class="tab-btn" id="btn-tab-log" onclick="switchTab('tab-log')">
                    <i class="fa-solid fa-shield-halved"></i> İşlem Geçmişi (Log)
                </button>
            </div>

            <!-- 1. SEKME: STOK LİSTESİ VE CANLI ARAMA -->
            <div id="tab-stok" class="tab-panel">
                <div class="content-card">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
                        <h2 class="content-card__title" style="margin-bottom:0;"><i class="fa-solid fa-box-archive"></i> Eczane Stok Durumu ve 155+ Güncel İlaç Havuzu</h2>
                        <div style="display:flex; gap:0.6rem; flex-wrap:wrap;">
                            <button onclick="clearSearch()" class="btn-primary" style="background: #0284c7; padding: 0.7rem 1.2rem; font-size: 0.98rem;">
                                <i class="fa-solid fa-list-check"></i> Tüm İlaçları Göster
                            </button>
                            <button onclick="location.reload()" class="btn-primary" style="background: var(--accent); padding: 0.7rem 1.2rem; font-size: 0.98rem;">
                                <i class="fa-solid fa-rotate"></i> Yenile
                            </button>
                            <button onclick="window.print()" class="btn-primary" style="background: #475569; padding: 0.7rem 1.2rem; font-size: 0.98rem;">
                                <i class="fa-solid fa-print"></i> Listeyi Yazdır
                            </button>
                        </div>
                    </div>

                    <!-- Canlı Arama Kutusu -->
                    <div class="search-bar">
                        <input type="text" id="searchInput" onkeyup="filterTable()" class="form-control" style="font-size: 1.1rem; padding: 0.9rem;" placeholder="🔍 155+ bilindik ürün (Parol, Arveles, Bepanthol vb.) veya barkod no ile ara...">
                    </div>

                    <div style="font-size: 0.98rem; color: var(--text-muted); margin-bottom: 1.25rem; font-weight: 600;">
                        * Stok miktarı <b>20'nin altında</b> olan veya son kullanma tarihi (SKT) geçen ürünler sistem tarafından otomatik olarak <span style="color: var(--danger); font-weight:bold;">KIRMIZI</span> renkle uyarılır.
                    </div>

                    <div style="overflow-x: auto; max-height: 580px;">
                        <table class="data-table" id="stockTable">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Barkod No</th>
                                    <th>İlaç / Krem Adı</th>
                                    <th>Kategori</th>
                                    <th>Tedarikçi Depo</th>
                                    <th>Stok Adedi</th>
                                    <th>Birim Fiyat</th>
                                    <th>Son Kullanma Tarihi</th>
                                    <th>Durum / Uyarı</th>
                                    <th style="min-width: 190px;">İşlemler</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($_SESSION['stok_tablosu'] as $stok): 
                                    $bugun = date("Y-m-d");
                                    $kritik = ($stok['adet'] < 20);
                                    $skt_gecmis = ($stok['skt'] <= $bugun);
                                    $riskli = $kritik || $skt_gecmis;
                                    $tedarikci_adi = $stok['tedarikci'] ?? 'Merkez Depo';
                                ?>
                                    <tr class="<?php echo $riskli ? 'highlight-danger' : ''; ?>">
                                        <td><?php echo $stok['id']; ?></td>
                                        <td><?php echo $stok['barkod']; ?></td>
                                        <td><strong><?php echo $stok['ad']; ?></strong></td>
                                        <td><?php echo $stok['kategori']; ?></td>
                                        <td><?php echo $tedarikci_adi; ?></td>
                                        <td><b><?php echo $stok['adet']; ?></b> adet</td>
                                        <td><?php echo number_format($stok['fiyat'], 2); ?> ₺</td>
                                        <td><?php echo $stok['skt']; ?></td>
                                        <td>
                                            <?php if ($skt_gecmis): ?>
                                                <i class="fa-solid fa-triangle-exclamation"></i> <b>SKT RİSKİ!</b>
                                            <?php elseif ($kritik): ?>
                                                <i class="fa-solid fa-triangle-exclamation"></i> <b>AZALAN STOK!</b>
                                            <?php else: ?>
                                                <span style="color: var(--primary);"><i class="fa-solid fa-circle-check"></i> Normal</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="display: flex; gap: 0.5rem; border: none;">
                                            <!-- STOK İKMAL FORMU -->
                                            <form method="POST" action="" onsubmit="return promptStokAdet(this, '<?php echo $stok['ad']; ?>');" style="display:inline;">
                                                <input type="hidden" name="islem" value="stok_artir">
                                                <input type="hidden" name="ilac_id" value="<?php echo $stok['id']; ?>">
                                                <input type="hidden" name="eklenen_adet" class="hidden-adet-input" value="50">
                                                <button type="submit" class="btn-action-add" onclick="clearSearchAndKeepTab('tab-stok')">
                                                    <i class="fa-solid fa-plus-circle"></i> Stok Ekle
                                                </button>
                                            </form>

                                            <a href="?sil_id=<?php echo $stok['id']; ?>" class="btn-action-delete" onclick="clearSearchAndKeepTab('tab-stok'); return confirm('Bu ürünü sistemden tamamen silmek istediğinize emin misiniz?');">
                                                <i class="fa-solid fa-trash-can"></i> Sil
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- 2. SEKME: İLAÇ / KREM EKLEME -->
            <div id="tab-ekle" class="tab-panel">
                <div class="content-card" style="max-width: 750px; margin: 0 auto;">
                    <h2 class="content-card__title"><i class="fa-solid fa-circle-plus"></i> Yeni İlaç, Krem ve Ürün Kaydı</h2>
                    <form method="POST" action="" onsubmit="setAktifSekme('tab-ekle')">
                        <input type="hidden" name="islem" value="ilac_ekle">
                        <div class="grid-2">
                            <div class="form-group">
                                <label>Barkod No:</label>
                                <input type="text" name="barkod" class="form-control" required placeholder="Örn: 869951499">
                            </div>
                            <div class="form-group">
                                <label>İlaç veya Krem Adı:</label>
                                <input type="text" name="ilac_adi" class="form-control" required placeholder="Örn: Arveles 25 mg / Bepanthol">
                            </div>
                        </div>
                        <div class="grid-2">
                            <div class="form-group">
                                <label>Ürün Kategorisi:</label>
                                <select name="kategori" class="form-control" required>
                                    <option value="">-- Kategori Seçin --</option>
                                    <?php foreach ($kategoriler as $kat): ?>
                                        <option value="<?php echo $kat; ?>"><?php echo $kat; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Tedarikçi Ecza Deposu:</label>
                                <select name="tedarikci" class="form-control" required>
                                    <option value="">-- Tedarikçi Seçin --</option>
                                    <?php foreach ($tedarikciler as $ted): ?>
                                        <option value="<?php echo $ted; ?>"><?php echo $ted; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="grid-2">
                            <div class="form-group">
                                <label>Stok Miktarı (Adet):</label>
                                <input type="number" name="stok_miktari" class="form-control" required min="1" value="50">
                            </div>
                            <div class="form-group">
                                <label>Birim Fiyat (TL):</label>
                                <input type="text" name="fiyat" class="form-control" required value="85.00">
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Son Kullanma Tarihi (SKT):</label>
                            <input type="date" name="skt" class="form-control" required>
                        </div>
                        <button type="submit" class="btn-primary" style="width: 100%; justify-content: center; margin-top: 1rem; padding: 1.05rem; font-size: 1.1rem;">
                            <i class="fa-solid fa-save"></i> Ürünü Kaydet
                        </button>
                    </form>
                </div>
            </div>

            <!-- 3. SEKME: HIZLI BARKOD POS & İLAÇ SATIŞI -->
            <div id="tab-satis" class="tab-panel">
                <div class="content-card" style="max-width: 800px; margin: 0 auto;">
                    <h2 class="content-card__title"><i class="fa-solid fa-cash-register"></i> Hızlı POS & İlaç/Krem Satış Modu</h2>
                    <form method="POST" action="" onsubmit="setAktifSekme('tab-satis')">
                        <input type="hidden" name="islem" value="ilac_satis">
                        
                        <div class="grid-2">
                            <div class="form-group">
                                <label>Hızlı Barkod Okut / Yaz:</label>
                                <input type="text" name="hizli_barkod" class="form-control" placeholder="Örn: 86995140001">
                            </div>
                            <div class="form-group">
                                <label>Veya Listeden Ürün Seç:</label>
                                <select name="ilac_id" class="form-control">
                                    <option value="">-- Ürün Seçiniz --</option>
                                    <?php foreach ($_SESSION['stok_tablosu'] as $urun): ?>
                                        <option value="<?php echo $urun['id']; ?>">
                                            <?php echo $urun['ad']; ?> (Barkod: <?php echo $urun['barkod']; ?> | Stok: <?php echo $urun['adet']; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Satış Miktarı (Adet):</label>
                            <input type="number" name="satis_adedi" class="form-control" required min="1" value="1">
                        </div>

                        <button type="submit" class="btn-primary" style="background: var(--accent); width: 100%; justify-content: center; padding: 1.05rem; font-size: 1.1rem;">
                            <i class="fa-solid fa-cart-shopping"></i> Satışı Onayla & Stoğu Düş
                        </button>
                    </form>

                    <!-- Gerçekleşen Son Satışlar -->
                    <?php if (count($_SESSION['satis_tablosu']) > 0): ?>
                        <h3 style="font-size: 1.15rem; font-weight: 800; margin-top: 2.25rem; margin-bottom: 0.85rem; color: var(--text-main);">Gerçekleşen Son Satışlar:</h3>
                        <div style="overflow-x: auto;">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Ürün Adı</th>
                                        <th>Satılan Adet</th>
                                        <th>Toplam Tutar</th>
                                        <th>İşlem Tarihi</th>
                                        <th>İşlem</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $satis_dizisi = array_reverse($_SESSION['satis_tablosu'], true);
                                    foreach ($satis_dizisi as $key => $s): 
                                    ?>
                                        <tr>
                                            <td><b><?php echo $s['ilac']; ?></b></td>
                                            <td><?php echo $s['adet']; ?> adet</td>
                                            <td><?php echo number_format($s['tutar'], 2); ?> ₺</td>
                                            <td><?php echo $s['tarih']; ?></td>
                                            <td>
                                                <a href="?satis_sil_key=<?php echo $key; ?>" class="btn-action-delete" onclick="setAktifSekme('tab-satis'); return confirm('Bu satışı iptal etmek ve ürünü stoğa geri iade etmek istiyor musunuz?');">
                                                    <i class="fa-solid fa-trash-can"></i> İptal Et & İade Et
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 4. SEKME: REÇETE İŞLEMLERİ -->
            <div id="tab-recete" class="tab-panel">
                <div class="content-card" style="max-width: 800px; margin: 0 auto;">
                    <h2 class="content-card__title"><i class="fa-solid fa-file-prescription"></i> Reçete İşlemleri & Türleri</h2>
                    <form method="POST" action="" onsubmit="setAktifSekme('tab-recete')">
                        <input type="hidden" name="islem" value="recete_giris">
                        <div class="grid-2">
                            <div class="form-group">
                                <label>Müşteri TC Kimlik No:</label>
                                <input type="text" name="tc_no" class="form-control" required maxlength="11" placeholder="11 haneli TC No">
                            </div>
                            <div class="form-group">
                                <label>Hasta Adı Soyadı:</label>
                                <input type="text" name="hasta_adi" class="form-control" required placeholder="Ad Soyad">
                            </div>
                        </div>
                        <div class="grid-2">
                            <div class="form-group">
                                <label>Reçete Türü / Sınıfı:</label>
                                <select name="recete_turu" class="form-control" required>
                                    <?php foreach ($recete_turleri as $rtur): ?>
                                        <option value="<?php echo $rtur; ?>"><?php echo $rtur; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Reçetedeki Ürünler / İlaçlar:</label>
                                <input type="text" name="recete_ilac" class="form-control" required placeholder="Örn: Parol, Arveles, Bepanthol">
                            </div>
                        </div>
                        <button type="submit" class="btn-primary" style="background: #2563eb; width: 100%; justify-content: center; padding: 1.05rem; font-size: 1.1rem;">
                            <i class="fa-solid fa-check-to-slot"></i> Reçeteyi İşle ve Teslim Et
                        </button>
                    </form>

                    <!-- Kayıtlı Reçeteler -->
                    <?php if (count($_SESSION['recete_tablosu']) > 0): ?>
                        <h3 style="font-size: 1.15rem; font-weight: 800; margin-top: 2.25rem; margin-bottom: 0.85rem; color: var(--text-main);">Kayıtlı Reçete İşlemleri:</h3>
                        <div style="overflow-x: auto;">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>TC No</th>
                                        <th>Hasta Adı</th>
                                        <th>Reçete Türü</th>
                                        <th>Ürün / İlaç</th>
                                        <th>Tarih</th>
                                        <th>İşlem</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $recete_dizisi = array_reverse($_SESSION['recete_tablosu'], true);
                                    foreach ($recete_dizisi as $key => $r): 
                                    ?>
                                        <tr>
                                            <td><?php echo $r['tc']; ?></td>
                                            <td><b><?php echo $r['hasta']; ?></b></td>
                                            <td><span style="background: #e0f2fe; color: #0369a1; padding: 0.25rem 0.6rem; border-radius: 6px; font-size: 0.88rem; font-weight:700;"><?php echo $r['tur']; ?></span></td>
                                            <td><?php echo $r['ilac']; ?></td>
                                            <td><?php echo $r['tarih']; ?></td>
                                            <td>
                                                <a href="?recete_sil_key=<?php echo $key; ?>" class="btn-action-delete" onclick="setAktifSekme('tab-recete'); return confirm('Bu reçete kaydını silmek istediğinize emin misiniz?');">
                                                    <i class="fa-solid fa-trash-can"></i> Sil
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 5. SEKME: İŞLEM GEÇMİŞİ (AUDIT TRAIL LOGLARI) -->
            <div id="tab-log" class="tab-panel">
                <div class="content-card">
                    <h2 class="content-card__title"><i class="fa-solid fa-shield-halved"></i> Sistem İşlem Geçmişi ve Güvenlik Logları</h2>
                    <p style="font-size: 0.98rem; color: var(--text-muted); margin-bottom: 1.5rem;">
                        Yöneticinin sistem içerisinde gerçekleştirdiği tüm işlemler (stok ekleme, ürün silme, satış, reçete kaydı vb.) kronolojik olarak aşağıda listelenmektedir.
                    </p>
                    <div style="overflow-x: auto; max-height: 520px;">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>İşlem Türü</th>
                                    <th>Açıklama / Detay</th>
                                    <th>İşlem Zamanı</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($_SESSION['islem_loglari']) > 0): ?>
                                    <?php foreach ($_SESSION['islem_loglari'] as $log): ?>
                                        <tr>
                                            <td><span style="background: var(--primary-light); color: var(--primary); padding: 0.25rem 0.6rem; border-radius: 6px; font-size: 0.88rem; font-weight: 700;"><?php echo $log['tip']; ?></span></td>
                                            <td><?php echo $log['detay']; ?></td>
                                            <td><i class="fa-regular fa-clock"></i> <?php echo $log['zaman']; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="3" style="text-align: center; color: var(--text-muted);">Henüz kaydedilmiş bir sistem logu bulunmuyor.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        <?php endif; ?>

    </main>

    <!-- JAVASCRIPT KODLARI -->
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            <?php if ($_SESSION['oturum_acik']): ?>
            // Chart.js Grafik Başlatma
            const ctx = document.getElementById('kategoriGrafik').getContext('2d');
            new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: <?php echo json_encode($grafik_etiketler); ?>,
                    datasets: [{
                        data: <?php echo json_encode($grafik_veriler); ?>,
                        backgroundColor: [
                            '#047857', '#0284c7', '#d97706', '#7c3aed', '#db2777', '#10b981', '#64748b'
                        ],
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'left',
                            labels: { boxWidth: 12, font: { size: 11, weight: 'bold' } }
                        }
                    }
                }
            });

            // Sayfa açıldığında arama çubuğunu KESİNLİKLE boşalt ve filtreyi kaldır
            let searchInput = document.getElementById('searchInput');
            if (searchInput) {
                searchInput.value = "";
                filterTable();
            }

            // Sekme Hafızası Kontrolü
            let aktifTab = localStorage.getItem('aktif_eczane_tab');
            if (aktifTab && document.getElementById(aktifTab)) {
                switchTab(aktifTab);
            } else {
                switchTab('tab-stok');
            }
            <?php endif; ?>
        });

        // Giriş / Kayıt Ol Ekranları Arası Geçiş Fonksiyonu
        function switchAuthTab(tur) {
            let panelGiris = document.getElementById('panelGiris');
            let panelKayit = document.getElementById('panelKayit');
            let btnAuthGiris = document.getElementById('btnAuthGiris');
            let btnAuthKayit = document.getElementById('btnAuthKayit');

            if (tur === 'giris') {
                panelGiris.classList.add('active');
                panelKayit.classList.remove('active');
                btnAuthGiris.classList.add('active');
                btnAuthKayit.classList.remove('active');
            } else {
                panelKayit.classList.add('active');
                panelGiris.classList.remove('active');
                btnAuthKayit.classList.add('active');
                btnAuthGiris.classList.remove('active');
            }
        }

        function setAktifSekme(tabId) {
            localStorage.setItem('aktif_eczane_tab', tabId);
        }

        function clearSearchAndKeepTab(tabId) {
            setAktifSekme(tabId);
            let input = document.getElementById('searchInput');
            if (input) {
                input.value = "";
                filterTable();
            }
        }

        function switchTab(tabId) {
            setAktifSekme(tabId);
            
            const panels = document.querySelectorAll('.tab-panel');
            panels.forEach(panel => panel.classList.remove('active'));

            const buttons = document.querySelectorAll('.tab-btn');
            buttons.forEach(btn => btn.classList.remove('active'));

            const hedefPanel = document.getElementById(tabId);
            if (hedefPanel) hedefPanel.classList.add('active');

            const mapBtn = {
                'tab-stok': 'btn-tab-stok',
                'tab-ekle': 'btn-tab-ekle',
                'tab-satis': 'btn-tab-satis',
                'tab-recete': 'btn-tab-recete',
                'tab-log': 'btn-tab-log'
            };

            const aktifBtn = document.getElementById(mapBtn[tabId]);
            if (aktifBtn) aktifBtn.classList.add('active');
        }

        function openTabByName(tabId) {
            clearSearch();
            switchTab(tabId);
        }

        function showCriticalOnly() {
            switchTab('tab-stok');
            let input = document.getElementById('searchInput');
            input.value = "AZALAN";
            filterTable();
        }

        function clearSearch() {
            let input = document.getElementById('searchInput');
            if (input) {
                input.value = "";
                filterTable();
            }
        }

        function promptStokAdet(formElement, ilacAdi) {
            let adet = prompt(ilacAdi + " için eklenecek yeni stok adet miktarını giriniz:", "50");
            if (adet !== null && adet !== "" && !isNaN(adet) && parseInt(adet) > 0) {
                formElement.querySelector('.hidden-adet-input').value = parseInt(adet);
                return true;
            }
            return false;
        }

        function filterTable() {
            let input = document.getElementById('searchInput');
            let filter = input.value.toLowerCase();
            let table = document.getElementById('stockTable');
            let tr = table.getElementsByTagName('tr');

            for (let i = 1; i < tr.length; i++) {
                let textContent = tr[i].textContent || tr[i].innerText;
                if (textContent.toLowerCase().indexOf(filter) > -1) {
                    tr[i].style.display = "";
                } else {
                    tr[i].style.display = "none";
                }
            }
        }
    </script>
</body>
</html>
