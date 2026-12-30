<?php
/**
 * ==========================================================================
 * ESS - Eczane Stok Otomasyon Sistemi (Giriş Noktası / Başlatıcı)
 * --------------------------------------------------------------------------
 * Bu dosya önce veritabanı bağlantı ve senkronizasyon katmanını (veritabani.php)
 * devreye alır, ardından HİÇBİR DEĞİŞİKLİK YAPILMAMIŞ orijinal proje kodunuzu
 * (eczane_kodlari.php) çalıştırır.
 * ==========================================================================
 */

require_once __DIR__ . '/veritabani.php';
require_once __DIR__ . '/eczane_kodlari.php';
