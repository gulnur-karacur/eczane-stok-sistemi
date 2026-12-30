# ESS - Eczane Stok Otomasyon Sistemi

**Geliştirici:** Gülnur Karacür (`254309255`)

Eczanelerde ilaç ve krem stoklarını takip etmek, barkodlu POS satışı yapmak, reçete kayıtlarını yönetmek ve tüm işlemleri gerçek zamanlı **MySQL / MariaDB (`PDO`)** veritabanında kayıt altına almak için geliştirilmiş kapsamlı **Eczane Stok Otomasyon Sistemi**.

---

## Canlı Bağlantılar

- **Canlı Demo (Vercel):** [Eczane Stok Sistemi - Gülnur Karacür (254309255)](https://eczane-stok-sistemi.vercel.app/)
- **Proje Tanıtım Videosu (YouTube):** [Eczane Stok Sistemi Tanıtım Videosu - Gülnur Karacür (254309255)](https://youtu.be/sia9GxpeTYQ?is=kJQcWbUXDIv6N0tF)

---

## Öne Çıkan Özellikler

- **Çoklu Yönetici / Eczacı Girişi & Kayıt Olma:** Dinamik kullanıcı kaydı ve veritabanı destekli oturum yönetimi.
- **155+ Güncel İlaç ve Krem Havuzu:** Kritik stok (`< 20 adet`) ve son kullanma tarihi (**SKT**) geçen ürünler için otomatik kırmızı risk uyarıları.
- **Canlı Arama & Kategori Analitiği:** `Chart.js` tabanlı kategori dağılım grafiği ve anlık barkod / ürün adı filtreleme.
- **Hızlı Barkod POS Satış & İptal / İade:** Barkod okutarak veya listeden seçerek anlık stok düşümü, satış iptalinde otomatik stok iadesi.
- **Reçete Yönetimi:** Normal, Yeşil, Kırmızı ve Mor reçete kayıt ve takip modülü.
- **İşlem Geçmişi (Audit Trail):** Tüm giriş, kayıt, stok ikmal, ürün silme, satış ve reçete işlemlerinin zaman damgalı güvenlik kaydı.
- **Otomatik Veritabanı Kurulumu (`PDO`):** İlk çalıştırmada `ess_eczane_db` veritabanını, 6 tabloyu ve başlangıç kayıtlarını otomatik oluşturur; `Prepared Statements` ile SQL Injection saldırılarına karşı tam koruma sağlar. MySQL servisi kapalı olduğunda yerel `PDO SQLite` yedek veritabanı devreye girer.

---

## Veritabanı Tablo Yapısı (`ess_eczane_db`)

| Tablo Adı | Açıklama | Temel Alanlar |
| :--- | :--- | :--- |
| `kullanicilar` | Sistem yöneticileri ve kayıtlı eczacı hesapları | `id`, `kadi` *(UNIQUE)*, `sifre`, `adsoyad`, `kayit_tarihi` |
| `stok_tablosu` | İlaç ve krem stok envanteri (155+ başlangıç kaydı) | `kayit_id`, `id`, `sira_no`, `barkod`, `ad`, `kategori`, `tedarikci`, `adet`, `fiyat`, `skt` |
| `satis_tablosu` | Gerçekleşen POS satış işlemleri | `id`, `ilac`, `adet`, `tutar`, `tarih` |
| `recete_tablosu` | Hasta TC ve reçete sınıfına göre işlenen reçeteler | `id`, `tc`, `hasta`, `tur`, `ilac`, `tarih` |
| `islem_loglari` | Sistem işlem geçmişi ve güvenlik logları | `id`, `tip`, `detay`, `zaman` |
| `oturumlar` | Aktif kullanıcı oturum durumları | `session_id`, `oturum_acik`, `aktif_kullanici`, `son_erisim` |

---

## Proje Dosya Yapısı

| Dosya | Açıklama |
| :--- | :--- |
| `index.php` | Veritabanı katmanını (`veritabani.php`) ve uygulama modülünü (`eczane_kodlari.php`) başlatan ana giriş noktası |
| `eczane_kodlari.php` | Uygulamanın arayüz, iş mantığı, POS satış, reçete, stok ikmal ve `Chart.js` grafik modülleri |
| `veritabani.php` | `PDO` ve `SessionHandlerInterface` tabanlı MySQL / MariaDB + SQLite otomatik veritabanı senkronizasyon ve bağlantı durum modülü |
| `veritabani.sql` | `phpMyAdmin` veya MySQL Workbench üzerinden içe aktarım için hazır `ess_eczane_db` SQL şeması ve 155 ilaç başlangıç verisi |
| `BASLAT.bat` | Windows üzerinde tek tıkla MySQL kontrolü ve uygulama başlatıcı |
| `PHPMYADMIN_VERITABANI_AC.bat` | Windows üzerinde tek tıkla MySQL kontrolü ve `phpMyAdmin` (`ess_eczane_db`) açıcı |
| `HIZLI_ERISIM_LINKLERI.html` | Uygulama, `phpMyAdmin` ve veritabanı bağlantı durumu için hızlı erişim paneli |
| `KURULUM_VE_KULLANIM.txt` | Adım adım kurulum, port yapılandırması ve kullanım kılavuzu |
| `api/index.php` & `vercel.json` | Bulut (Vercel Serverless PHP) canlı demo dağıtım yapılandırması |

---

## Kurulum ve Çalıştırma (XAMPP / WampServer / MySQL)

1. Proje klasörünü `C:\xampp\htdocs\ESS_Eczane_Otomasyonu` (veya `C:\wamp64\www\ESS_Eczane_Otomasyonu`) dizinine kopyalayın.
2. **Apache** ve **MySQL** servislerini başlatın *(veya klasördeki `BASLAT.bat` dosyasına çift tıklayın)*.
3. Tarayıcıdan `http://localhost/ESS_Eczane_Otomasyonu/` adresini açın:
   - Sistem `ess_eczane_db` veritabanını, tabloları ve 155 ilaç kaydını **otomatik olarak** oluşturur.
   - İsteğe bağlı olarak `phpMyAdmin` (`http://localhost/phpmyadmin/`) üzerinden `veritabani.sql` dosyasını manuel de içe aktarabilirsiniz.
   - Veritabanı bağlantı durumunu ve tablo kayıt sayılarını canlı görmek için `http://localhost/ESS_Eczane_Otomasyonu/veritabani.php` adresini ziyaret edebilirsiniz.

---

## Varsayılan Giriş Bilgileri

| Rol | Kullanıcı Adı | Şifre |
| :--- | :--- | :--- |
| Sistem Yöneticisi | `admin` | `1234` |
| Uzman Eczacı | `eczaci` | `5678` |
