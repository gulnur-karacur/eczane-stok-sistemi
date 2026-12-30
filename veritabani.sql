-- ==========================================================================
-- ESS - Eczane Stok Otomasyon Sistemi | MySQL / MariaDB Veritabanı Şeması
-- Veritabanı Adı: ess_eczane_db
-- Not: Uygulama çalıştırıldığında bu veritabanı ve tablolar otomatik olarak
-- oluşturulur. İsterseniz phpMyAdmin üzerinden bu dosyayı manuel de içe aktarabilirsiniz.
-- ==========================================================================

SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS `ess_eczane_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_turkish_ci;
USE `ess_eczane_db`;

-- 1. Kullanıcılar Tablosu
CREATE TABLE IF NOT EXISTS `kullanicilar` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `kadi` VARCHAR(100) NOT NULL UNIQUE,
    `sifre` VARCHAR(255) NOT NULL,
    `adsoyad` VARCHAR(150) NOT NULL,
    `kayit_tarihi` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- 2. Stok Tablosu (155+ İlaç ve Krem Havuzu)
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- 3. POS Satış Tablosu
CREATE TABLE IF NOT EXISTS `satis_tablosu` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `ilac` VARCHAR(255) NOT NULL,
    `adet` INT NOT NULL,
    `tutar` DECIMAL(10,2) NOT NULL,
    `tarih` VARCHAR(30) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- 4. Reçete İşlemleri Tablosu
CREATE TABLE IF NOT EXISTS `recete_tablosu` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `tc` VARCHAR(20) NOT NULL,
    `hasta` VARCHAR(150) NOT NULL,
    `tur` VARCHAR(100) NOT NULL,
    `ilac` VARCHAR(255) NOT NULL,
    `tarih` VARCHAR(30) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- 5. Sistem İşlem Geçmişi (Audit Log) Tablosu
CREATE TABLE IF NOT EXISTS `islem_loglari` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `tip` VARCHAR(100) NOT NULL,
    `detay` TEXT NOT NULL,
    `zaman` VARCHAR(30) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- 6. Aktif Oturumlar Tablosu
CREATE TABLE IF NOT EXISTS `oturumlar` (
    `session_id` VARCHAR(128) PRIMARY KEY,
    `oturum_acik` TINYINT NOT NULL DEFAULT 0,
    `aktif_kullanici` VARCHAR(150) NOT NULL DEFAULT '',
    `son_erisim` INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- Varsayılan Kullanıcılar
INSERT IGNORE INTO `kullanicilar` (`kadi`, `sifre`, `adsoyad`) VALUES
('admin', '1234', 'Sistem Yöneticisi'),
('eczaci', '5678', 'Uzman Eczacı');

-- Başlangıç 155 İlaç ve Krem Kaydı
INSERT INTO `stok_tablosu` (`id`, `sira_no`, `barkod`, `ad`, `kategori`, `tedarikci`, `adet`, `fiyat`, `skt`) VALUES
(1, 1000, '86995140001', 'Parol 500 mg Tablet (3. Kutu)', 'Ağrı Kesici', 'Merkez Ecza Deposu', 17, 531.50, '2027-09-29'),
(2, 1001, '86995140002', 'Arveles 25 mg Film Tablet (1. Kutu)', 'Ağrı Kesici', 'Selçuk Ecza Deposu', 55, 460.50, '2027-06-29'),
(3, 1002, '86995140003', 'Majezik 100 mg Tablet (2. Kutu)', 'Ağrı Kesici', 'Selçuk Ecza Deposu', 20, 404.50, '2028-06-29'),
(4, 1003, '86995140004', 'Dolorex 50 mg Draje (1. Kutu)', 'Ağrı Kesici', 'Selçuk Ecza Deposu', 134, 313.50, '2029-10-29'),
(5, 1004, '86995140005', 'Coraspin 100 mg Tablet (2. Kutu)', 'Ağrı Kesici', 'Selçuk Ecza Deposu', 19, 336.50, '2029-09-29'),
(6, 1005, '86995140006', 'Apranax Fort 550 mg (3. Kutu)', 'Ağrı Kesici', 'Hedef Ecza Deposu', 115, 468.50, '2028-09-29'),
(7, 1006, '86995140007', 'Voltaren Emulgel %1 (1. Kutu)', 'Ağrı Kesici', 'Selçuk Ecza Deposu', 40, 506.50, '2029-08-29'),
(8, 1007, '86995140008', 'Amoklavin BID 1000 mg (3. Kutu)', 'Antibiyotik', 'Selçuk Ecza Deposu', 31, 635.50, '2028-10-29'),
(9, 1008, '86995140009', 'Augmentin BID 1000 mg (3. Kutu)', 'Antibiyotik', 'Ankara Farma Depo', 10, 411.50, '2027-01-03'),
(10, 1009, '86995140010', 'Klamoks BID 1000 mg (3. Kutu)', 'Antibiyotik', 'Hedef Ecza Deposu', 39, 592.50, '2027-09-29'),
(11, 1010, '86995140011', 'Cipro 500 mg Tablet (3. Kutu)', 'Antibiyotik', 'Hedef Ecza Deposu', 77, 633.50, '2028-10-29'),
(12, 1011, '86995140012', 'Macrol 500 mg Tablet (1. Kutu)', 'Antibiyotik', 'Doğu Ecza', 169, 551.50, '2028-08-29'),
(13, 1012, '86995140013', 'Aferin Forte Tablet (1. Kutu)', 'Şurup / Soğuk Algınlığı', 'Merkez Ecza Deposu', 173, 366.50, '2028-08-29'),
(14, 1013, '86995140014', 'Tylolhot Poşet Granül (3. Kutu)', 'Şurup / Soğuk Algınlığı', 'Doğu Ecza', 143, 376.50, '2028-09-29'),
(15, 1014, '86995140015', 'Ibucold C Tablet (3. Kutu)', 'Şurup / Soğuk Algınlığı', 'Selçuk Ecza Deposu', 31, 490.50, '2025-05-10'),
(16, 1015, '86995140016', 'Dolven Pediyatrik Şurup (1. Kutu)', 'Şurup / Soğuk Algınlığı', 'Selçuk Ecza Deposu', 134, 385.50, '2028-04-29'),
(17, 1016, '86995140017', 'Benical Cold Tablet (2. Kutu)', 'Şurup / Soğuk Algınlığı', 'Hedef Ecza Deposu', 123, 186.50, '2028-11-29'),
(18, 1017, '86995140018', 'Nexium 40 mg Tablet (3. Kutu)', 'Mide & Sindirim', 'Hedef Ecza Deposu', 40, 473.50, '2027-01-03'),
(19, 1018, '86995140019', 'Lansor 30 mg Kapsül (2. Kutu)', 'Mide & Sindirim', 'Ankara Farma Depo', 19, 529.50, '2028-10-29'),
(20, 1019, '86995140020', 'Gaviscon Double Action Şurup (3. Kutu)', 'Mide & Sindirim', 'Selçuk Ecza Deposu', 130, 259.50, '2028-11-29'),
(21, 1020, '86995140021', 'Rennie Çiğneme Tableti (1. Kutu)', 'Mide & Sindirim', 'Doğu Ecza', 177, 382.50, '2027-06-29'),
(22, 1021, '86995140022', 'Metpamid 10 mg Tablet (1. Kutu)', 'Mide & Sindirim', 'Doğu Ecza', 139, 485.50, '2028-02-29'),
(23, 1022, '86995140023', 'Bepanthol Merhem 30 gr (1. Kutu)', 'Dermatoloji & Kremler', 'Merkez Ecza Deposu', 53, 185.50, '2029-03-29'),
(24, 1023, '86995140024', 'Travocort Krem 15 gr (2. Kutu)', 'Dermatoloji & Kremler', 'Ankara Farma Depo', 30, 189.50, '2027-06-29'),
(25, 1024, '86995140025', 'Madecassol Merhem 40 gr (3. Kutu)', 'Dermatoloji & Kremler', 'Doğu Ecza', 44, 332.50, '2029-05-29'),
(26, 1025, '86995140026', 'Fucidin %2 Krem 20 gr (1. Kutu)', 'Dermatoloji & Kremler', 'Selçuk Ecza Deposu', 109, 183.50, '2028-01-29'),
(27, 1026, '86995140027', 'Hametan Merhem 30 gr (2. Kutu)', 'Dermatoloji & Kremler', 'Selçuk Ecza Deposu', 49, 144.50, '2027-01-03'),
(28, 1027, '86995140028', 'Stilex Jel 30 gr (2. Kutu)', 'Dermatoloji & Kremler', 'Hedef Ecza Deposu', 138, 411.50, '2029-05-29'),
(29, 1028, '86995140029', 'Terramycin Göz Merhemi (3. Kutu)', 'Dermatoloji & Kremler', 'Hedef Ecza Deposu', 21, 464.50, '2028-01-29'),
(30, 1029, '86995140030', 'Dermovate %0.05 Krem (2. Kutu)', 'Dermatoloji & Kremler', 'Selçuk Ecza Deposu', 91, 612.50, '2025-05-10'),
(31, 1030, '86995140031', 'Beloc Zok 50 mg Tablet (2. Kutu)', 'Kardiyoloji & Tansiyon', 'Ankara Farma Depo', 164, 645.50, '2028-09-29'),
(32, 1031, '86995140032', 'Glifor 1000 mg Tablet (1. Kutu)', 'Kardiyoloji & Tansiyon', 'Doğu Ecza', 122, 461.50, '2027-09-29'),
(33, 1032, '86995140033', 'Euthyrox 50 mcg Tablet (2. Kutu)', 'Kardiyoloji & Tansiyon', 'Doğu Ecza', 103, 571.50, '2029-09-29'),
(34, 1033, '86995140034', 'Bemiks C Film Tablet (1. Kutu)', 'Vitamin & Takviye', 'Doğu Ecza', 127, 101.50, '2028-01-29'),
(35, 1034, '86995140035', 'Supradyn Energy Tablet (3. Kutu)', 'Vitamin & Takviye', 'Doğu Ecza', 71, 637.50, '2027-07-29'),
(36, 1035, '86995140036', 'Ocean D3 K2 Damla (3. Kutu)', 'Vitamin & Takviye', 'Ankara Farma Depo', 150, 287.50, '2027-01-03'),
(37, 1036, '86995140037', 'Parol 500 mg Tablet (2. Kutu)', 'Ağrı Kesici', 'Doğu Ecza', 59, 303.50, '2029-01-29'),
(38, 1037, '86995140038', 'Arveles 25 mg Film Tablet (3. Kutu)', 'Ağrı Kesici', 'Hedef Ecza Deposu', 79, 346.50, '2029-09-29'),
(39, 1038, '86995140039', 'Majezik 100 mg Tablet (2. Kutu)', 'Ağrı Kesici', 'Ankara Farma Depo', 32, 599.50, '2029-12-29'),
(40, 1039, '86995140040', 'Dolorex 50 mg Draje (1. Kutu)', 'Ağrı Kesici', 'Hedef Ecza Deposu', 129, 237.50, '2027-06-29'),
(41, 1040, '86995140041', 'Coraspin 100 mg Tablet (3. Kutu)', 'Ağrı Kesici', 'Doğu Ecza', 143, 331.50, '2029-07-29'),
(42, 1041, '86995140042', 'Apranax Fort 550 mg (2. Kutu)', 'Ağrı Kesici', 'Selçuk Ecza Deposu', 134, 102.50, '2027-06-29'),
(43, 1042, '86995140043', 'Voltaren Emulgel %1 (2. Kutu)', 'Ağrı Kesici', 'Merkez Ecza Deposu', 133, 577.50, '2028-11-29'),
(44, 1043, '86995140044', 'Amoklavin BID 1000 mg (1. Kutu)', 'Antibiyotik', 'Ankara Farma Depo', 108, 389.50, '2029-08-29'),
(45, 1044, '86995140045', 'Augmentin BID 1000 mg (1. Kutu)', 'Antibiyotik', 'Selçuk Ecza Deposu', 10, 322.50, '2025-05-10'),
(46, 1045, '86995140046', 'Klamoks BID 1000 mg (2. Kutu)', 'Antibiyotik', 'Merkez Ecza Deposu', 141, 253.50, '2029-07-29'),
(47, 1046, '86995140047', 'Cipro 500 mg Tablet (2. Kutu)', 'Antibiyotik', 'Hedef Ecza Deposu', 118, 376.50, '2028-09-29'),
(48, 1047, '86995140048', 'Macrol 500 mg Tablet (1. Kutu)', 'Antibiyotik', 'Merkez Ecza Deposu', 44, 221.50, '2029-07-29'),
(49, 1048, '86995140049', 'Aferin Forte Tablet (2. Kutu)', 'Şurup / Soğuk Algınlığı', 'Merkez Ecza Deposu', 128, 50.50, '2029-08-29'),
(50, 1049, '86995140050', 'Tylolhot Poşet Granül (2. Kutu)', 'Şurup / Soğuk Algınlığı', 'Merkez Ecza Deposu', 21, 370.50, '2029-03-01'),
(51, 1050, '86995140051', 'Ibucold C Tablet (2. Kutu)', 'Şurup / Soğuk Algınlığı', 'Ankara Farma Depo', 56, 93.50, '2029-04-29'),
(52, 1051, '86995140052', 'Dolven Pediyatrik Şurup (2. Kutu)', 'Şurup / Soğuk Algınlığı', 'Merkez Ecza Deposu', 112, 490.50, '2028-12-29'),
(53, 1052, '86995140053', 'Benical Cold Tablet (1. Kutu)', 'Şurup / Soğuk Algınlığı', 'Doğu Ecza', 44, 568.50, '2029-01-29'),
(54, 1053, '86995140054', 'Nexium 40 mg Tablet (1. Kutu)', 'Mide & Sindirim', 'Merkez Ecza Deposu', 119, 171.50, '2027-01-03'),
(55, 1054, '86995140055', 'Lansor 30 mg Kapsül (3. Kutu)', 'Mide & Sindirim', 'Selçuk Ecza Deposu', 72, 190.50, '2028-11-29'),
(56, 1055, '86995140056', 'Gaviscon Double Action Şurup (1. Kutu)', 'Mide & Sindirim', 'Hedef Ecza Deposu', 5, 428.50, '2028-12-29'),
(57, 1056, '86995140057', 'Rennie Çiğneme Tableti (3. Kutu)', 'Mide & Sindirim', 'Ankara Farma Depo', 84, 78.50, '2028-03-29'),
(58, 1057, '86995140058', 'Metpamid 10 mg Tablet (2. Kutu)', 'Mide & Sindirim', 'Merkez Ecza Deposu', 65, 482.50, '2029-01-29'),
(59, 1058, '86995140059', 'Bepanthol Merhem 30 gr (1. Kutu)', 'Dermatoloji & Kremler', 'Selçuk Ecza Deposu', 15, 132.50, '2029-07-29'),
(60, 1059, '86995140060', 'Travocort Krem 15 gr (3. Kutu)', 'Dermatoloji & Kremler', 'Merkez Ecza Deposu', 58, 378.50, '2025-05-10'),
(61, 1060, '86995140061', 'Madecassol Merhem 40 gr (3. Kutu)', 'Dermatoloji & Kremler', 'Doğu Ecza', 82, 170.50, '2028-09-29'),
(62, 1061, '86995140062', 'Fucidin %2 Krem 20 gr (1. Kutu)', 'Dermatoloji & Kremler', 'Merkez Ecza Deposu', 31, 63.50, '2027-06-29'),
(63, 1062, '86995140063', 'Hametan Merhem 30 gr (2. Kutu)', 'Dermatoloji & Kremler', 'Hedef Ecza Deposu', 89, 101.50, '2027-01-03'),
(64, 1063, '86995140064', 'Stilex Jel 30 gr (2. Kutu)', 'Dermatoloji & Kremler', 'Ankara Farma Depo', 160, 558.50, '2028-04-29'),
(65, 1064, '86995140065', 'Terramycin Göz Merhemi (1. Kutu)', 'Dermatoloji & Kremler', 'Merkez Ecza Deposu', 63, 61.50, '2028-03-29'),
(66, 1065, '86995140066', 'Dermovate %0.05 Krem (2. Kutu)', 'Dermatoloji & Kremler', 'Ankara Farma Depo', 49, 132.50, '2027-11-29'),
(67, 1066, '86995140067', 'Beloc Zok 50 mg Tablet (3. Kutu)', 'Kardiyoloji & Tansiyon', 'Merkez Ecza Deposu', 35, 553.50, '2029-03-01'),
(68, 1067, '86995140068', 'Glifor 1000 mg Tablet (1. Kutu)', 'Kardiyoloji & Tansiyon', 'Doğu Ecza', 86, 169.50, '2028-06-29'),
(69, 1068, '86995140069', 'Euthyrox 50 mcg Tablet (2. Kutu)', 'Kardiyoloji & Tansiyon', 'Ankara Farma Depo', 110, 606.50, '2027-11-29'),
(70, 1069, '86995140070', 'Bemiks C Film Tablet (1. Kutu)', 'Vitamin & Takviye', 'Merkez Ecza Deposu', 89, 485.50, '2028-01-29'),
(71, 1070, '86995140071', 'Supradyn Energy Tablet (3. Kutu)', 'Vitamin & Takviye', 'Selçuk Ecza Deposu', 44, 146.50, '2029-09-29'),
(72, 1071, '86995140072', 'Ocean D3 K2 Damla (2. Kutu)', 'Vitamin & Takviye', 'Ankara Farma Depo', 135, 305.50, '2027-01-03'),
(73, 1072, '86995140073', 'Parol 500 mg Tablet (2. Kutu)', 'Ağrı Kesici', 'Hedef Ecza Deposu', 123, 491.50, '2029-09-29'),
(74, 1073, '86995140074', 'Arveles 25 mg Film Tablet (3. Kutu)', 'Ağrı Kesici', 'Merkez Ecza Deposu', 99, 327.50, '2029-05-29'),
(75, 1074, '86995140075', 'Majezik 100 mg Tablet (3. Kutu)', 'Ağrı Kesici', 'Selçuk Ecza Deposu', 145, 474.50, '2025-05-10'),
(76, 1075, '86995140076', 'Dolorex 50 mg Draje (1. Kutu)', 'Ağrı Kesici', 'Ankara Farma Depo', 164, 335.50, '2028-01-29'),
(77, 1076, '86995140077', 'Coraspin 100 mg Tablet (2. Kutu)', 'Ağrı Kesici', 'Doğu Ecza', 115, 176.50, '2027-06-29'),
(78, 1077, '86995140078', 'Apranax Fort 550 mg (2. Kutu)', 'Ağrı Kesici', 'Ankara Farma Depo', 174, 295.50, '2029-08-29'),
(79, 1078, '86995140079', 'Voltaren Emulgel %1 (3. Kutu)', 'Ağrı Kesici', 'Ankara Farma Depo', 43, 426.50, '2028-12-29'),
(80, 1079, '86995140080', 'Amoklavin BID 1000 mg (1. Kutu)', 'Antibiyotik', 'Merkez Ecza Deposu', 125, 395.50, '2027-12-29'),
(81, 1080, '86995140081', 'Augmentin BID 1000 mg (2. Kutu)', 'Antibiyotik', 'Selçuk Ecza Deposu', 110, 612.50, '2027-01-03'),
(82, 1081, '86995140082', 'Klamoks BID 1000 mg (3. Kutu)', 'Antibiyotik', 'Doğu Ecza', 99, 67.50, '2027-07-29'),
(83, 1082, '86995140083', 'Cipro 500 mg Tablet (2. Kutu)', 'Antibiyotik', 'Doğu Ecza', 145, 678.50, '2027-12-29'),
(84, 1083, '86995140084', 'Macrol 500 mg Tablet (1. Kutu)', 'Antibiyotik', 'Ankara Farma Depo', 58, 134.50, '2027-11-29'),
(85, 1084, '86995140085', 'Aferin Forte Tablet (1. Kutu)', 'Şurup / Soğuk Algınlığı', 'Merkez Ecza Deposu', 102, 629.50, '2028-01-29'),
(86, 1085, '86995140086', 'Tylolhot Poşet Granül (1. Kutu)', 'Şurup / Soğuk Algınlığı', 'Hedef Ecza Deposu', 138, 351.50, '2029-06-29'),
(87, 1086, '86995140087', 'Ibucold C Tablet (3. Kutu)', 'Şurup / Soğuk Algınlığı', 'Merkez Ecza Deposu', 78, 405.50, '2029-05-29'),
(88, 1087, '86995140088', 'Dolven Pediyatrik Şurup (2. Kutu)', 'Şurup / Soğuk Algınlığı', 'Hedef Ecza Deposu', 92, 260.50, '2028-09-29'),
(89, 1088, '86995140089', 'Benical Cold Tablet (1. Kutu)', 'Şurup / Soğuk Algınlığı', 'Selçuk Ecza Deposu', 25, 77.50, '2027-09-29'),
(90, 1089, '86995140090', 'Nexium 40 mg Tablet (3. Kutu)', 'Mide & Sindirim', 'Selçuk Ecza Deposu', 85, 100.50, '2025-05-10'),
(91, 1090, '86995140091', 'Lansor 30 mg Kapsül (1. Kutu)', 'Mide & Sindirim', 'Hedef Ecza Deposu', 83, 201.50, '2028-11-29'),
(92, 1091, '86995140092', 'Gaviscon Double Action Şurup (3. Kutu)', 'Mide & Sindirim', 'Ankara Farma Depo', 141, 205.50, '2028-09-29'),
(93, 1092, '86995140093', 'Rennie Çiğneme Tableti (1. Kutu)', 'Mide & Sindirim', 'Ankara Farma Depo', 31, 335.50, '2029-09-29'),
(94, 1093, '86995140094', 'Metpamid 10 mg Tablet (2. Kutu)', 'Mide & Sindirim', 'Doğu Ecza', 138, 457.50, '2029-05-29'),
(95, 1094, '86995140095', 'Bepanthol Merhem 30 gr (3. Kutu)', 'Dermatoloji & Kremler', 'Selçuk Ecza Deposu', 167, 504.50, '2029-03-29'),
(96, 1095, '86995140096', 'Travocort Krem 15 gr (3. Kutu)', 'Dermatoloji & Kremler', 'Hedef Ecza Deposu', 11, 624.50, '2028-03-29'),
(97, 1096, '86995140097', 'Madecassol Merhem 40 gr (3. Kutu)', 'Dermatoloji & Kremler', 'Doğu Ecza', 33, 122.50, '2028-11-29'),
(98, 1097, '86995140098', 'Fucidin %2 Krem 20 gr (2. Kutu)', 'Dermatoloji & Kremler', 'Hedef Ecza Deposu', 175, 549.50, '2029-12-29'),
(99, 1098, '86995140099', 'Hametan Merhem 30 gr (2. Kutu)', 'Dermatoloji & Kremler', 'Merkez Ecza Deposu', 126, 414.50, '2027-01-03'),
(100, 1099, '86995140100', 'Stilex Jel 30 gr (2. Kutu)', 'Dermatoloji & Kremler', 'Hedef Ecza Deposu', 108, 476.50, '2027-12-29'),
(101, 1100, '86995140101', 'Terramycin Göz Merhemi (2. Kutu)', 'Dermatoloji & Kremler', 'Ankara Farma Depo', 150, 139.50, '2029-12-29'),
(102, 1101, '86995140102', 'Dermovate %0.05 Krem (1. Kutu)', 'Dermatoloji & Kremler', 'Hedef Ecza Deposu', 36, 670.50, '2028-09-29'),
(103, 1102, '86995140103', 'Beloc Zok 50 mg Tablet (2. Kutu)', 'Kardiyoloji & Tansiyon', 'Ankara Farma Depo', 112, 603.50, '2028-02-29'),
(104, 1103, '86995140104', 'Glifor 1000 mg Tablet (3. Kutu)', 'Kardiyoloji & Tansiyon', 'Ankara Farma Depo', 157, 497.50, '2028-01-29'),
(105, 1104, '86995140105', 'Euthyrox 50 mcg Tablet (1. Kutu)', 'Kardiyoloji & Tansiyon', 'Hedef Ecza Deposu', 35, 313.50, '2025-05-10'),
(106, 1105, '86995140106', 'Bemiks C Film Tablet (2. Kutu)', 'Vitamin & Takviye', 'Doğu Ecza', 163, 331.50, '2029-05-29'),
(107, 1106, '86995140107', 'Supradyn Energy Tablet (2. Kutu)', 'Vitamin & Takviye', 'Doğu Ecza', 63, 108.50, '2028-02-29'),
(108, 1107, '86995140108', 'Ocean D3 K2 Damla (1. Kutu)', 'Vitamin & Takviye', 'Ankara Farma Depo', 178, 583.50, '2027-01-03'),
(109, 1108, '86995140109', 'Parol 500 mg Tablet (3. Kutu)', 'Ağrı Kesici', 'Doğu Ecza', 17, 345.50, '2027-10-29'),
(110, 1109, '86995140110', 'Arveles 25 mg Film Tablet (2. Kutu)', 'Ağrı Kesici', 'Ankara Farma Depo', 122, 59.50, '2027-11-29'),
(111, 1110, '86995140111', 'Majezik 100 mg Tablet (2. Kutu)', 'Ağrı Kesici', 'Ankara Farma Depo', 44, 345.50, '2028-09-29'),
(112, 1111, '86995140112', 'Dolorex 50 mg Draje (1. Kutu)', 'Ağrı Kesici', 'Doğu Ecza', 143, 123.50, '2029-09-29'),
(113, 1112, '86995140113', 'Coraspin 100 mg Tablet (2. Kutu)', 'Ağrı Kesici', 'Doğu Ecza', 140, 674.50, '2029-12-29'),
(114, 1113, '86995140114', 'Apranax Fort 550 mg (2. Kutu)', 'Ağrı Kesici', 'Selçuk Ecza Deposu', 148, 488.50, '2029-08-29'),
(115, 1114, '86995140115', 'Voltaren Emulgel %1 (2. Kutu)', 'Ağrı Kesici', 'Selçuk Ecza Deposu', 58, 560.50, '2027-08-29'),
(116, 1115, '86995140116', 'Amoklavin BID 1000 mg (2. Kutu)', 'Antibiyotik', 'Hedef Ecza Deposu', 93, 351.50, '2028-05-29'),
(117, 1116, '86995140117', 'Augmentin BID 1000 mg (3. Kutu)', 'Antibiyotik', 'Merkez Ecza Deposu', 59, 202.50, '2027-01-03'),
(118, 1117, '86995140118', 'Klamoks BID 1000 mg (2. Kutu)', 'Antibiyotik', 'Hedef Ecza Deposu', 135, 346.50, '2028-09-29'),
(119, 1118, '86995140119', 'Cipro 500 mg Tablet (3. Kutu)', 'Antibiyotik', 'Doğu Ecza', 128, 439.50, '2027-08-29'),
(120, 1119, '86995140120', 'Macrol 500 mg Tablet (2. Kutu)', 'Antibiyotik', 'Doğu Ecza', 125, 104.50, '2025-05-10'),
(121, 1120, '86995140121', 'Aferin Forte Tablet (3. Kutu)', 'Şurup / Soğuk Algınlığı', 'Merkez Ecza Deposu', 73, 581.50, '2028-04-29'),
(122, 1121, '86995140122', 'Tylolhot Poşet Granül (3. Kutu)', 'Şurup / Soğuk Algınlığı', 'Ankara Farma Depo', 145, 203.50, '2028-09-29'),
(123, 1122, '86995140123', 'Ibucold C Tablet (2. Kutu)', 'Şurup / Soğuk Algınlığı', 'Merkez Ecza Deposu', 52, 264.50, '2027-11-29'),
(124, 1123, '86995140124', 'Dolven Pediyatrik Şurup (1. Kutu)', 'Şurup / Soğuk Algınlığı', 'Hedef Ecza Deposu', 65, 503.50, '2028-01-29'),
(125, 1124, '86995140125', 'Benical Cold Tablet (3. Kutu)', 'Şurup / Soğuk Algınlığı', 'Merkez Ecza Deposu', 15, 668.50, '2029-11-29'),
(126, 1125, '86995140126', 'Nexium 40 mg Tablet (3. Kutu)', 'Mide & Sindirim', 'Selçuk Ecza Deposu', 171, 169.50, '2027-01-03'),
(127, 1126, '86995140127', 'Lansor 30 mg Kapsül (1. Kutu)', 'Mide & Sindirim', 'Ankara Farma Depo', 53, 175.50, '2029-11-29'),
(128, 1127, '86995140128', 'Gaviscon Double Action Şurup (3. Kutu)', 'Mide & Sindirim', 'Selçuk Ecza Deposu', 121, 386.50, '2028-07-29'),
(129, 1128, '86995140129', 'Rennie Çiğneme Tableti (1. Kutu)', 'Mide & Sindirim', 'Doğu Ecza', 40, 406.50, '2028-02-29'),
(130, 1129, '86995140130', 'Metpamid 10 mg Tablet (1. Kutu)', 'Mide & Sindirim', 'Hedef Ecza Deposu', 65, 555.50, '2029-06-29'),
(131, 1130, '86995140131', 'Bepanthol Merhem 30 gr (1. Kutu)', 'Dermatoloji & Kremler', 'Doğu Ecza', 128, 161.50, '2028-10-29'),
(132, 1131, '86995140132', 'Travocort Krem 15 gr (3. Kutu)', 'Dermatoloji & Kremler', 'Merkez Ecza Deposu', 134, 605.50, '2027-11-29'),
(133, 1132, '86995140133', 'Madecassol Merhem 40 gr (2. Kutu)', 'Dermatoloji & Kremler', 'Hedef Ecza Deposu', 15, 299.50, '2028-07-29'),
(134, 1133, '86995140134', 'Fucidin %2 Krem 20 gr (2. Kutu)', 'Dermatoloji & Kremler', 'Hedef Ecza Deposu', 31, 99.50, '2029-09-29'),
(135, 1134, '86995140135', 'Hametan Merhem 30 gr (3. Kutu)', 'Dermatoloji & Kremler', 'Hedef Ecza Deposu', 27, 445.50, '2025-05-10'),
(136, 1135, '86995140136', 'Stilex Jel 30 gr (2. Kutu)', 'Dermatoloji & Kremler', 'Hedef Ecza Deposu', 14, 201.50, '2027-08-29'),
(137, 1136, '86995140137', 'Terramycin Göz Merhemi (1. Kutu)', 'Dermatoloji & Kremler', 'Doğu Ecza', 131, 253.50, '2027-12-29'),
(138, 1137, '86995140138', 'Dermovate %0.05 Krem (1. Kutu)', 'Dermatoloji & Kremler', 'Hedef Ecza Deposu', 108, 561.50, '2029-04-29'),
(139, 1138, '86995140139', 'Beloc Zok 50 mg Tablet (1. Kutu)', 'Kardiyoloji & Tansiyon', 'Selçuk Ecza Deposu', 86, 603.50, '2027-10-29'),
(140, 1139, '86995140140', 'Glifor 1000 mg Tablet (1. Kutu)', 'Kardiyoloji & Tansiyon', 'Hedef Ecza Deposu', 19, 164.50, '2027-09-29'),
(141, 1140, '86995140141', 'Euthyrox 50 mcg Tablet (2. Kutu)', 'Kardiyoloji & Tansiyon', 'Hedef Ecza Deposu', 93, 618.50, '2028-06-29'),
(142, 1141, '86995140142', 'Bemiks C Film Tablet (3. Kutu)', 'Vitamin & Takviye', 'Doğu Ecza', 111, 98.50, '2029-07-29'),
(143, 1142, '86995140143', 'Supradyn Energy Tablet (3. Kutu)', 'Vitamin & Takviye', 'Merkez Ecza Deposu', 176, 147.50, '2028-12-29'),
(144, 1143, '86995140144', 'Ocean D3 K2 Damla (2. Kutu)', 'Vitamin & Takviye', 'Hedef Ecza Deposu', 40, 57.50, '2027-01-03'),
(145, 1144, '86995140145', 'Parol 500 mg Tablet (1. Kutu)', 'Ağrı Kesici', 'Merkez Ecza Deposu', 158, 470.50, '2028-12-29'),
(146, 1145, '86995140146', 'Arveles 25 mg Film Tablet (2. Kutu)', 'Ağrı Kesici', 'Doğu Ecza', 137, 248.50, '2029-05-29'),
(147, 1146, '86995140147', 'Majezik 100 mg Tablet (2. Kutu)', 'Ağrı Kesici', 'Ankara Farma Depo', 21, 548.50, '2029-10-29'),
(148, 1147, '86995140148', 'Dolorex 50 mg Draje (2. Kutu)', 'Ağrı Kesici', 'Hedef Ecza Deposu', 43, 312.50, '2028-10-29'),
(149, 1148, '86995140149', 'Coraspin 100 mg Tablet (3. Kutu)', 'Ağrı Kesici', 'Hedef Ecza Deposu', 143, 324.50, '2029-03-29'),
(150, 1149, '86995140150', 'Apranax Fort 550 mg (1. Kutu)', 'Ağrı Kesici', 'Hedef Ecza Deposu', 173, 628.50, '2025-05-10'),
(151, 1150, '86995140151', 'Voltaren Emulgel %1 (2. Kutu)', 'Ağrı Kesici', 'Doğu Ecza', 142, 59.50, '2029-11-29'),
(152, 1151, '86995140152', 'Amoklavin BID 1000 mg (1. Kutu)', 'Antibiyotik', 'Hedef Ecza Deposu', 112, 349.50, '2028-09-29'),
(153, 1152, '86995140153', 'Augmentin BID 1000 mg (1. Kutu)', 'Antibiyotik', 'Selçuk Ecza Deposu', 122, 659.50, '2027-01-03'),
(154, 1153, '86995140154', 'Klamoks BID 1000 mg (2. Kutu)', 'Antibiyotik', 'Hedef Ecza Deposu', 142, 431.50, '2028-01-29'),
(155, 1154, '86995140155', 'Cipro 500 mg Tablet (2. Kutu)', 'Antibiyotik', 'Merkez Ecza Deposu', 54, 238.50, '2027-11-29');
