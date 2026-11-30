-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Anamakine: 127.0.0.1:3306
-- Üretim Zamanı: 30 Kas 2026, 18:32:18
-- Sunucu sürümü: 8.4.7
-- PHP Sürümü: 8.3.28

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Veritabanı: `rrestoran_db`
--

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `kasa`
--

DROP TABLE IF EXISTS `kasa`;
CREATE TABLE IF NOT EXISTS `kasa` (
  `id` int NOT NULL AUTO_INCREMENT,
  `toplam_restoran_bakiye` decimal(10,2) DEFAULT '0.00',
  `toplam_bagis_bakiye` decimal(10,2) DEFAULT '0.00',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Tablo döküm verisi `kasa`
--

INSERT INTO `kasa` (`id`, `toplam_restoran_bakiye`, `toplam_bagis_bakiye`) VALUES
(1, 9345.00, 274.00);

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `kategoriler`
--

DROP TABLE IF EXISTS `kategoriler`;
CREATE TABLE IF NOT EXISTS `kategoriler` (
  `id` int NOT NULL AUTO_INCREMENT,
  `kategori_adi` varchar(100) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Tablo döküm verisi `kategoriler`
--

INSERT INTO `kategoriler` (`id`, `kategori_adi`) VALUES
(1, 'Çorbalar'),
(2, 'Kebap & Izgaralar'),
(3, 'Tava & Spesiyal Yemekler'),
(4, 'Pide, Lahmacun & Burger'),
(5, 'Salata & Ara Sıcaklar'),
(6, 'Tatlılar'),
(7, 'Soğuk İçecekler'),
(8, 'Sıcak İçecekler');

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `masalar`
--

DROP TABLE IF EXISTS `masalar`;
CREATE TABLE IF NOT EXISTS `masalar` (
  `id` int NOT NULL AUTO_INCREMENT,
  `masa_no` varchar(50) NOT NULL,
  `durum` enum('bos','dolu','rezerve') DEFAULT 'bos',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Tablo döküm verisi `masalar`
--

INSERT INTO `masalar` (`id`, `masa_no`, `durum`) VALUES
(1, 'Masa 1', 'dolu'),
(2, 'Masa 2', 'dolu'),
(3, 'Masa 3', 'dolu'),
(4, 'Masa 4', 'dolu'),
(5, 'Masa 5', 'bos'),
(11, 'Masa 6', 'bos'),
(12, 'Masa 7', 'bos'),
(13, 'Masa 8', 'bos'),
(14, 'Masa 9', 'bos'),
(15, 'Masa 10', 'bos'),
(16, 'Masa 11', 'bos'),
(17, 'Masa 12', 'bos'),
(18, 'masa 13', 'bos');

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `personel`
--

DROP TABLE IF EXISTS `personel`;
CREATE TABLE IF NOT EXISTS `personel` (
  `id` int NOT NULL AUTO_INCREMENT,
  `kullanici_adi` varchar(50) NOT NULL,
  `sifre_hash` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kullanici_adi` (`kullanici_adi`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Tablo döküm verisi `personel`
--

INSERT INTO `personel` (`id`, `kullanici_adi`, `sifre_hash`) VALUES
(1, 'admin', '$2y$10$YTTdenyGPEy2VNSbnj4dnOs4Wn3TZ0yFj6AgSKsytikAQ75Sy.9Ae');

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `personeller`
--

DROP TABLE IF EXISTS `personeller`;
CREATE TABLE IF NOT EXISTS `personeller` (
  `id` int NOT NULL AUTO_INCREMENT,
  `ad_soyad` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `rol` enum('admin','garson') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'garson',
  `pin_kodu` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  `son_giris` datetime DEFAULT NULL,
  `olusturma_tarihi` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pin_kodu` (`pin_kodu`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Tablo döküm verisi `personeller`
--

INSERT INTO `personeller` (`id`, `ad_soyad`, `rol`, `pin_kodu`, `aktif`, `son_giris`, `olusturma_tarihi`) VALUES
(1, 'Sistem Yöneticisi', 'admin', '1111', 1, '2026-11-30 21:29:58', '2026-11-25 18:36:14'),
(3, 'Salon Garsonu', 'garson', '2222', 1, '2026-11-30 21:29:30', '2026-11-25 18:36:14');

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `siparisler`
--

DROP TABLE IF EXISTS `siparisler`;
CREATE TABLE IF NOT EXISTS `siparisler` (
  `id` int NOT NULL AUTO_INCREMENT,
  `masa_id` int NOT NULL,
  `toplam_tutar` decimal(10,2) DEFAULT '0.00',
  `bagis_tutari` decimal(10,2) DEFAULT '0.00',
  `siparis_notu` text,
  `durum` varchar(30) NOT NULL DEFAULT 'taslak',
  `tarih` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `mutfak_gizle` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `masa_id` (`masa_id`)
) ENGINE=InnoDB AUTO_INCREMENT=55 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Tablo döküm verisi `siparisler`
--

INSERT INTO `siparisler` (`id`, `masa_id`, `toplam_tutar`, `bagis_tutari`, `siparis_notu`, `durum`, `tarih`, `mutfak_gizle`) VALUES
(1, 1, 240.00, 10.00, 'addef', 'iptal', '2026-11-07 10:58:18', 0),
(2, 1, 240.00, 10.00, 'fs', 'tamamlandi', '2026-11-07 11:40:08', 0),
(3, 5, 720.00, 10.00, 'vsfvsvv', '', '2026-11-07 11:40:22', 0),
(4, 2, 530.00, 10.00, '', 'tamamlandi', '2026-11-07 11:51:25', 1),
(5, 3, 60.00, 10.00, '', 'iptal', '2026-11-07 11:52:33', 0),
(6, 1, 290.00, 10.00, 'e', '', '2026-11-07 12:05:46', 0),
(7, 1, 25.00, 5.00, 'vd', '', '2026-11-07 12:06:04', 0),
(8, 5, 240.00, 0.00, NULL, 'iptal', '2026-11-07 12:12:46', 0),
(9, 1, 240.00, 10.00, '', '', '2026-11-07 12:21:24', 0),
(10, 1, 240.00, 10.00, '', '', '2026-11-07 12:23:09', 0),
(11, 1, 510.00, 10.00, 'fs', '', '2026-11-07 12:26:19', 0),
(12, 1, 290.00, 10.00, '', '', '2026-11-07 12:28:23', 0),
(13, 1, 240.00, 10.00, '', 'tamamlandi', '2026-11-07 12:30:14', 0),
(14, 1, 580.00, 10.00, '', 'iptal', '2026-11-07 12:32:26', 0),
(15, 1, 770.00, 10.00, '', 'iptal', '2026-11-07 12:34:08', 0),
(16, 2, 240.00, 10.00, '', 'tamamlandi', '2026-11-07 12:34:42', 1),
(17, 1, 45.00, 5.00, '', 'iptal', '2026-11-08 12:44:04', 0),
(18, 2, 240.00, 10.00, 'nn', 'tamamlandi', '2026-11-08 13:34:51', 1),
(19, 1, 290.00, 0.00, 'x', 'iptal', '2026-11-08 13:36:42', 0),
(20, 4, 530.00, 10.00, '', 'tamamlandi', '2026-11-08 13:38:53', 0),
(29, 1, 680.00, 10.00, 'gdfg', 'tamamlandi', '2026-11-24 18:34:31', 0),
(30, 1, 80.00, 10.00, '', 'tamamlandi', '2026-11-25 18:48:04', 0),
(31, 1, 215.00, 5.00, 'cdv', 'tamamlandi', '2026-11-25 19:07:26', 0),
(32, 2, 80.00, 10.00, '', 'tamamlandi', '2026-11-25 19:22:11', 1),
(34, 1, 590.00, 10.00, 'Soğuk olsun', 'tamamlandi', '2026-11-26 13:05:32', 0),
(35, 3, 135.00, 0.00, NULL, 'taslak', '2026-11-26 13:19:28', 0),
(36, 1, 85.00, 5.00, '', 'tamamlandi', '2026-11-26 13:36:39', 0),
(37, 3, 135.00, 0.00, '', 'tamamlandi', '2026-11-26 13:40:01', 0),
(38, 3, 135.00, 15.00, '', 'tamamlandi', '2026-11-26 13:41:54', 0),
(39, 4, 405.00, 5.00, '', 'tamamlandi', '2026-11-26 13:51:25', 0),
(40, 13, 85.00, 0.00, '', 'tamamlandi', '2026-11-26 14:05:06', 0),
(41, 12, 135.00, 0.00, '', 'tamamlandi', '2026-11-26 14:05:32', 0),
(42, 16, 135.00, 15.00, '', 'tamamlandi', '2026-11-26 14:20:57', 0),
(43, 4, 155.00, 45.00, '', 'tamamlandi', '2026-11-26 14:21:32', 0),
(44, 16, 220.00, 30.00, '', 'tamamlandi', '2026-11-26 14:21:56', 0),
(45, 16, 220.00, 30.00, '', 'tamamlandi', '2026-11-26 14:22:19', 0),
(46, 4, 75.00, 0.00, '', 'tamamlandi', '2026-11-26 14:41:22', 0),
(47, 16, 270.00, 22.00, '', 'tamamlandi', '2026-11-26 14:58:01', 0),
(48, 2, 85.00, 5.00, '', 'tamamlandi', '2026-11-26 15:00:58', 1),
(49, 11, 135.00, 0.00, '', 'tamamlandi', '2026-11-26 15:06:41', 1),
(50, 11, 135.00, 5.00, '', 'tamamlandi', '2026-11-26 15:07:41', 1),
(51, 4, 75.00, 22.00, '', 'tamamlandi', '2026-11-26 15:21:25', 0),
(52, 1, 75.00, 0.00, '', 'hazirlaniyor', '2026-11-27 16:24:38', 0),
(53, 2, 330.00, 55.00, '', 'bekliyor', '2026-11-30 12:34:07', 0),
(54, 3, 135.00, 0.00, '', 'bekliyor', '2026-11-30 12:35:29', 0);

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `siparis_detay`
--

DROP TABLE IF EXISTS `siparis_detay`;
CREATE TABLE IF NOT EXISTS `siparis_detay` (
  `id` int NOT NULL AUTO_INCREMENT,
  `siparis_id` int NOT NULL,
  `urun_id` int NOT NULL,
  `adet` int NOT NULL,
  `birim_fiyat` decimal(10,2) NOT NULL,
  `notlar` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `siparis_id` (`siparis_id`),
  KEY `urun_id` (`urun_id`)
) ENGINE=InnoDB AUTO_INCREMENT=75 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Tablo döküm verisi `siparis_detay`
--

INSERT INTO `siparis_detay` (`id`, `siparis_id`, `urun_id`, `adet`, `birim_fiyat`, `notlar`) VALUES
(39, 29, 12, 1, 345.00, ''),
(40, 29, 10, 1, 290.00, 'Soğansız (Soğan Gelmesin), İyi Pişmiş Olsun, Ekstra Islak Mendil & Peçete'),
(41, 29, 63, 1, 45.00, ''),
(42, 30, 2, 1, 80.00, ''),
(43, 31, 2, 1, 80.00, ''),
(44, 31, 4, 1, 135.00, ''),
(45, 32, 2, 1, 80.00, ''),
(47, 34, 32, 1, 280.00, ''),
(48, 34, 63, 1, 45.00, ''),
(49, 34, 1, 1, 75.00, ''),
(50, 34, 75, 1, 35.00, ''),
(51, 34, 53, 1, 155.00, ''),
(52, 35, 4, 1, 135.00, ''),
(53, 36, 3, 1, 85.00, ''),
(54, 37, 4, 1, 135.00, ''),
(55, 38, 4, 1, 135.00, ''),
(56, 39, 80, 1, 85.00, ''),
(57, 39, 14, 1, 320.00, ''),
(58, 40, 7, 1, 85.00, ''),
(59, 41, 4, 1, 135.00, ''),
(60, 42, 4, 1, 135.00, ''),
(61, 43, 53, 1, 155.00, ''),
(62, 44, 4, 1, 135.00, ''),
(63, 44, 7, 1, 85.00, ''),
(64, 45, 4, 1, 135.00, ''),
(65, 45, 7, 1, 85.00, ''),
(66, 46, 1, 1, 75.00, ''),
(67, 47, 4, 2, 135.00, ''),
(68, 48, 3, 1, 85.00, ''),
(69, 49, 4, 1, 135.00, ''),
(70, 50, 4, 1, 135.00, ''),
(71, 51, 1, 1, 75.00, ''),
(72, 52, 1, 1, 75.00, ''),
(73, 53, 11, 1, 330.00, ''),
(74, 54, 4, 1, 135.00, '');

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `urunler`
--

DROP TABLE IF EXISTS `urunler`;
CREATE TABLE IF NOT EXISTS `urunler` (
  `id` int NOT NULL AUTO_INCREMENT,
  `kategori_id` int NOT NULL,
  `urun_adi` varchar(150) NOT NULL,
  `fiyat` decimal(10,2) NOT NULL,
  `stok_miktari` int DEFAULT '100',
  `resim` varchar(255) DEFAULT NULL,
  `silindi` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `kategori_id` (`kategori_id`)
) ENGINE=InnoDB AUTO_INCREMENT=81 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Tablo döküm verisi `urunler`
--

INSERT INTO `urunler` (`id`, `kategori_id`, `urun_adi`, `fiyat`, `stok_miktari`, `resim`, `silindi`) VALUES
(1, 1, 'Süzme Mercimek Çorbası', 75.00, 31, 'https://images.unsplash.com/photo-1547592166-23ac45744acd?auto=format&fit=crop&w=600&q=80', 0),
(2, 1, 'Ezogelin Çorbası', 80.00, 27, 'https://images.unsplash.com/photo-1603105037880-880cd3edfb0d?auto=format&fit=crop&w=600&q=80', 1),
(3, 1, 'Kremalı Tavuk Suyu Çorbası', 85.00, 23, 'https://images.unsplash.com/photo-1604152135912-04a022e23696?auto=format&fit=crop&w=600&q=80', 0),
(4, 1, 'Kelle Paça Çorbası', 135.00, 6, 'https://images.unsplash.com/photo-1588566565463-180a5b2090d2?auto=format&fit=crop&w=600&q=80', 0),
(5, 1, 'İşkembe Çorbası', 125.00, 18, 'https://images.unsplash.com/photo-1616501268209-edfff098fdd2?auto=format&fit=crop&w=600&q=80', 0),
(6, 1, 'Yayla Çorbası', 75.00, 25, 'https://images.unsplash.com/photo-1594756202469-9ff9799b2e4e?auto=format&fit=crop&w=600&q=80', 0),
(7, 1, 'Kremalı Mantar Çorbası', 85.00, 19, 'https://images.unsplash.com/photo-1547592180-85f173990554?auto=format&fit=crop&w=600&q=80', 0),
(8, 1, 'Kaşarlı Domates Çorbası', 80.00, 24, 'https://images.unsplash.com/photo-1578020190125-f4f7c18bc9cb?auto=format&fit=crop&w=600&q=80', 0),
(9, 2, 'Adana Kebap (Acılı)', 290.00, 30, 'https://images.unsplash.com/photo-1555939594-58d7cb561ad1?auto=format&fit=crop&w=600&q=80', 0),
(10, 2, 'Urfa Kebap (Acısız)', 290.00, 29, 'https://images.unsplash.com/photo-1599487488170-d11ec9c172f0?auto=format&fit=crop&w=600&q=80', 0),
(11, 2, 'Beyti Sarma Kebap', 330.00, 19, 'https://images.unsplash.com/photo-1633321702518-7feccafb94d5?auto=format&fit=crop&w=600&q=80', 0),
(12, 2, 'Alinazik Kebap', 345.00, 17, 'https://images.unsplash.com/photo-1603360946369-dc9bb6258143?auto=format&fit=crop&w=600&q=80', 0),
(13, 2, 'Patlıcanlı Kebap', 340.00, 16, 'https://images.unsplash.com/photo-1529193591184-b1d58069ecdd?auto=format&fit=crop&w=600&q=80', 0),
(14, 2, 'Domatesli Kebap', 320.00, 17, 'https://images.unsplash.com/photo-1615937657715-bc7b4b7962c1?auto=format&fit=crop&w=600&q=80', 0),
(15, 2, 'İskender Kebap', 325.00, 25, 'https://images.unsplash.com/photo-1529006557810-274b9b2fc783?auto=format&fit=crop&w=600&q=80', 0),
(16, 2, 'Izgara Kuzu Şiş', 350.00, 20, 'https://images.unsplash.com/photo-1600891964092-4316c288032e?auto=format&fit=crop&w=600&q=80', 0),
(17, 2, 'Kuzu Pirzola Izgara', 390.00, 15, 'https://images.unsplash.com/photo-1558030006-450675393462?auto=format&fit=crop&w=600&q=80', 0),
(18, 2, 'Kuzu Çöp Şiş', 335.00, 22, 'https://images.unsplash.com/photo-1607116176195-b81b1f41f536?auto=format&fit=crop&w=600&q=80', 0),
(19, 2, 'Tavuk Şiş', 220.00, 32, 'https://images.unsplash.com/photo-1532550907401-a500c9a57435?auto=format&fit=crop&w=600&q=80', 0),
(20, 2, 'Izgara Tavuk Pirzola', 235.00, 28, 'https://images.unsplash.com/photo-1598515214211-89d3c73ae83b?auto=format&fit=crop&w=600&q=80', 0),
(21, 2, 'Tavuk Kanat Izgara', 230.00, 26, 'https://images.unsplash.com/photo-1527477396000-e27163b481c2?auto=format&fit=crop&w=600&q=80', 0),
(22, 2, 'Kasap Köfte Izgara', 255.00, 30, 'https://images.unsplash.com/photo-1529042410759-befb1204b468?auto=format&fit=crop&w=600&q=80', 0),
(23, 3, 'Kremalı Mantarlı Tavuk', 240.00, 24, 'https://images.unsplash.com/photo-1604908176997-125f25cc6f3d?auto=format&fit=crop&w=600&q=80', 0),
(24, 3, 'Köri Soslu Tavuk', 235.00, 24, 'https://images.unsplash.com/photo-1565557623262-b51c2513a641?auto=format&fit=crop&w=600&q=80', 0),
(25, 3, 'Barbekü Soslu Tavuk', 240.00, 22, 'https://images.unsplash.com/photo-1606728035253-49e8a23146de?auto=format&fit=crop&w=600&q=80', 0),
(26, 3, 'Güveçte Tavuk Sote', 230.00, 20, 'https://images.unsplash.com/photo-1598514983318-2f64f8f4796c?auto=format&fit=crop&w=600&q=80', 0),
(27, 3, 'Çoban Kavurma (Et Sote)', 330.00, 18, 'https://images.unsplash.com/photo-1534939561126-855b8675edd7?auto=format&fit=crop&w=600&q=80', 0),
(28, 3, 'Hünkar Beğendi', 340.00, 16, 'https://images.unsplash.com/photo-1546833999-b9f581a1996d?auto=format&fit=crop&w=600&q=80', 0),
(29, 3, 'Kayseri Mantısı (Yoğurtlu)', 215.00, 25, 'https://images.unsplash.com/photo-1534422298391-e4f8c172dddb?auto=format&fit=crop&w=600&q=80', 0),
(30, 3, 'Güveçte Kuru Fasulye & Pilav', 195.00, 25, 'https://images.unsplash.com/photo-1512058564366-18510be2db19?auto=format&fit=crop&w=600&q=80', 0),
(31, 4, 'Kuşbaşılı Kaşarlı Pide', 265.00, 22, 'https://images.unsplash.com/photo-1513104890138-7c749659a591?auto=format&fit=crop&w=600&q=80', 0),
(32, 4, 'Kavurmalı Kaşarlı Pide', 280.00, 19, 'https://images.unsplash.com/photo-1565299624946-b28f40a0ae38?auto=format&fit=crop&w=600&q=80', 0),
(33, 4, 'Kıymalı Pide', 230.00, 25, 'https://images.unsplash.com/photo-1593560708920-61dd98c46a4e?auto=format&fit=crop&w=600&q=80', 0),
(34, 4, 'Kaşarlı Pide', 210.00, 25, 'https://images.unsplash.com/photo-1571407970349-bc81e7e96d47?auto=format&fit=crop&w=600&q=80', 0),
(35, 4, 'Sucuklu Kaşarlı Pide', 240.00, 22, 'https://images.unsplash.com/photo-1628840042765-356cda07504e?auto=format&fit=crop&w=600&q=80', 0),
(36, 4, 'Karışık Spesiyal Pide', 285.00, 18, 'https://images.unsplash.com/photo-1604382354936-07c5d9983bd3?auto=format&fit=crop&w=600&q=80', 0),
(37, 4, 'Taş Fırın Lahmacun (2 Adet)', 160.00, 40, 'https://images.unsplash.com/photo-1574071318508-1cdbab80d002?auto=format&fit=crop&w=600&q=80', 0),
(38, 4, 'Antep Usulü Acılı Lahmacun (2 Adet)', 170.00, 35, 'https://images.unsplash.com/photo-1590947132387-155cc02f3212?auto=format&fit=crop&w=600&q=80', 0),
(39, 4, 'RestoPlus Gurme Burger', 250.00, 28, 'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=600&q=80', 0),
(40, 4, 'Double Cheddar Burger', 295.00, 22, 'https://images.unsplash.com/photo-1553979459-d2229ba7433b?auto=format&fit=crop&w=600&q=80', 0),
(41, 4, 'Barbekü Füme Etli Burger', 285.00, 20, 'https://images.unsplash.com/photo-1594212699903-ec8a3eca50f5?auto=format&fit=crop&w=600&q=80', 0),
(42, 4, 'Çıtır Tavuk Burger', 215.00, 28, 'https://images.unsplash.com/photo-1615297928064-24977384d0da?auto=format&fit=crop&w=600&q=80', 0),
(43, 5, 'Çoban Salata', 85.00, 35, 'https://images.unsplash.com/photo-1540420773420-3366772f4999?auto=format&fit=crop&w=600&q=80', 0),
(44, 5, 'Gavurdağı Salatası', 115.00, 25, 'https://images.unsplash.com/photo-1512621776951-a57141f2eefd?auto=format&fit=crop&w=600&q=80', 0),
(45, 5, 'Mevsim Salatası', 80.00, 30, 'https://images.unsplash.com/photo-1607532941433-304659e8198a?auto=format&fit=crop&w=600&q=80', 0),
(46, 5, 'Akdeniz Yeşillikleri Salatası', 120.00, 24, 'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?auto=format&fit=crop&w=600&q=80', 0),
(47, 5, 'Izgara Tavuklu Sezar Salata', 180.00, 22, 'https://images.unsplash.com/photo-1550304943-4f24f54ddde9?auto=format&fit=crop&w=600&q=80', 0),
(48, 5, 'Ton Balıklı Salata', 185.00, 20, 'https://images.unsplash.com/photo-1546793665-c74683f339c1?auto=format&fit=crop&w=600&q=80', 0),
(49, 5, 'Baharatlı Elma Dilim Patates', 95.00, 40, 'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?auto=format&fit=crop&w=600&q=80', 0),
(50, 5, 'Klasik Parmak Patates Kızartması', 90.00, 40, 'https://images.unsplash.com/photo-1576107232684-1279f390859f?auto=format&fit=crop&w=600&q=80', 0),
(51, 5, 'İçli Köfte (2 Adet)', 125.00, 25, 'https://images.unsplash.com/photo-1601050690597-df0568f70950?auto=format&fit=crop&w=600&q=80', 0),
(52, 5, 'Paçanga Böreği (2 Adet)', 130.00, 22, 'https://images.unsplash.com/photo-1541592106381-b31e9677c0e5?auto=format&fit=crop&w=600&q=80', 0),
(53, 6, 'Antep Fıstıklı Baklava (3 Dilim)', 155.00, 28, 'https://images.unsplash.com/photo-1598110750624-207050c4f28c?auto=format&fit=crop&w=600&q=80', 0),
(54, 6, 'Cevizli Ev Baklavası (3 Dilim)', 135.00, 28, 'https://images.unsplash.com/photo-1519676867240-f03562e64548?auto=format&fit=crop&w=600&q=80', 0),
(55, 6, 'Havuç Dilim Baklava (Dondurmalı)', 175.00, 20, 'https://images.unsplash.com/photo-1617806501553-d3a6a3a7b227?auto=format&fit=crop&w=600&q=80', 0),
(56, 6, 'Hatay Usulü Künefe', 150.00, 25, 'https://images.unsplash.com/photo-1576618148400-f54bed99fcfd?auto=format&fit=crop&w=600&q=80', 0),
(57, 6, 'Fırın Sütlaç', 95.00, 30, 'https://images.unsplash.com/photo-1488477181946-6428a0291777?auto=format&fit=crop&w=600&q=80', 0),
(58, 6, 'Karamelli Trileçe', 105.00, 25, 'https://images.unsplash.com/photo-1571115177098-24ec42ed204d?auto=format&fit=crop&w=600&q=80', 0),
(59, 6, 'Frambuazlı Trileçe', 105.00, 22, 'https://images.unsplash.com/photo-1565958011703-44f9829ba187?auto=format&fit=crop&w=600&q=80', 0),
(60, 6, 'Çikolatalı Sufle', 130.00, 22, 'https://images.unsplash.com/photo-1624353365286-3f8d62daad51?auto=format&fit=crop&w=600&q=80', 0),
(61, 6, 'Kazandibi', 95.00, 24, 'https://images.unsplash.com/photo-1551024506-0bccd828d307?auto=format&fit=crop&w=600&q=80', 0),
(62, 6, 'San Sebastian Cheesecake', 145.00, 20, 'https://images.unsplash.com/photo-1533134242443-d4fd215305ad?auto=format&fit=crop&w=600&q=80', 0),
(63, 7, 'Coca-Cola (330 ml)', 45.00, 58, 'https://images.unsplash.com/photo-1622483767028-3f66f32aef97?auto=format&fit=crop&w=600&q=80', 0),
(64, 7, 'Coca-Cola Zero (330 ml)', 45.00, 50, 'https://images.unsplash.com/photo-1554866585-cd94860890b7?auto=format&fit=crop&w=600&q=80', 0),
(65, 7, 'Sprite (330 ml)', 45.00, 50, 'https://images.unsplash.com/photo-1556881286-fc6915169721?auto=format&fit=crop&w=600&q=80', 0),
(66, 7, 'Fanta Portakal (330 ml)', 45.00, 45, 'https://images.unsplash.com/photo-1613478223719-2ab802602423?auto=format&fit=crop&w=600&q=80', 0),
(67, 7, 'Fuse Tea Şeftali (330 ml)', 45.00, 45, 'https://images.unsplash.com/photo-1556679343-c7306c1976bc?auto=format&fit=crop&w=600&q=80', 0),
(68, 7, 'Fuse Tea Limon (330 ml)', 45.00, 40, 'https://images.unsplash.com/photo-1499638673689-79a0b5115d87?auto=format&fit=crop&w=600&q=80', 0),
(69, 7, 'Niğde Gazozu (250 ml)', 40.00, 40, 'https://images.unsplash.com/photo-1581006852262-e4307cf6283a?auto=format&fit=crop&w=600&q=80', 0),
(70, 7, 'Ev Yapımı Naneli Limonata', 65.00, 35, 'https://images.unsplash.com/photo-1513558161293-cdaf765ed2fd?auto=format&fit=crop&w=600&q=80', 0),
(71, 7, 'Yayık Ayran (300 ml)', 35.00, 55, 'https://images.unsplash.com/photo-1572490122747-3968b75cc699?auto=format&fit=crop&w=600&q=80', 0),
(72, 7, 'Adana Şalgam Suyu (330 ml)', 40.00, 40, 'https://images.unsplash.com/photo-1553530666-ba11a7da3888?auto=format&fit=crop&w=600&q=80', 0),
(73, 7, 'Su (500 ml)', 15.00, 100, 'https://images.unsplash.com/photo-1548839140-29a749e1cf4d?auto=format&fit=crop&w=600&q=80', 0),
(74, 8, 'Demleme Türk Çayı', 25.00, 80, 'https://images.unsplash.com/photo-1576092768241-dec231879fc3?auto=format&fit=crop&w=600&q=80', 0),
(75, 8, 'Fincan Çay (Büyük Boy)', 35.00, 59, 'https://images.unsplash.com/photo-1544787219-7f47ccb76574?auto=format&fit=crop&w=600&q=80', 0),
(76, 8, 'Geleneksel Türk Kahvesi', 65.00, 45, 'https://images.unsplash.com/photo-1514432324607-a09d9b4aefdd?auto=format&fit=crop&w=600&q=80', 0),
(77, 8, 'Menengiç / Dibek Kahvesi', 70.00, 35, 'https://images.unsplash.com/photo-1572442388796-11668a67e53d?auto=format&fit=crop&w=600&q=80', 0),
(78, 8, 'Filtre Kahve', 75.00, 40, 'https://images.unsplash.com/photo-1497935586351-b67a49e012bf?auto=format&fit=crop&w=600&q=80', 0),
(79, 8, 'Cafe Latte', 85.00, 35, 'https://images.unsplash.com/photo-1561882468-9110e03e0f78?auto=format&fit=crop&w=600&q=80', 0),
(80, 8, 'Cappuccino', 85.00, 34, 'https://images.unsplash.com/photo-1534778101976-62847782c213?auto=format&fit=crop&w=600&q=80', 0);

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `urun_degerlendirmeleri`
--

DROP TABLE IF EXISTS `urun_degerlendirmeleri`;
CREATE TABLE IF NOT EXISTS `urun_degerlendirmeleri` (
  `id` int NOT NULL AUTO_INCREMENT,
  `siparis_id` int NOT NULL,
  `urun_id` int NOT NULL,
  `puan` tinyint NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_siparis_urun` (`siparis_id`,`urun_id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Tablo döküm verisi `urun_degerlendirmeleri`
--

INSERT INTO `urun_degerlendirmeleri` (`id`, `siparis_id`, `urun_id`, `puan`, `created_at`) VALUES
(1, 47, 4, 4, '2026-11-26 15:00:22'),
(2, 50, 4, 2, '2026-11-26 15:20:09'),
(3, 51, 1, 3, '2026-11-26 15:21:57');

--
-- Dökümü yapılmış tablolar için kısıtlamalar
--

--
-- Tablo kısıtlamaları `siparisler`
--
ALTER TABLE `siparisler`
  ADD CONSTRAINT `siparisler_ibfk_1` FOREIGN KEY (`masa_id`) REFERENCES `masalar` (`id`) ON DELETE CASCADE;

--
-- Tablo kısıtlamaları `siparis_detay`
--
ALTER TABLE `siparis_detay`
  ADD CONSTRAINT `siparis_detay_ibfk_1` FOREIGN KEY (`siparis_id`) REFERENCES `siparisler` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `siparis_detay_ibfk_2` FOREIGN KEY (`urun_id`) REFERENCES `urunler` (`id`) ON DELETE CASCADE;

--
-- Tablo kısıtlamaları `urunler`
--
ALTER TABLE `urunler`
  ADD CONSTRAINT `urunler_ibfk_1` FOREIGN KEY (`kategori_id`) REFERENCES `kategoriler` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
