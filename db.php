<?php

ini_set('display_errors', 0);
error_reporting(0);

try {
    
    $db = new PDO("mysql:host=localhost;dbname=rrestoran_db;charset=utf8mb4", "root", "");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    
    $enumCheck =$db->query("SHOW CREATE TABLE siparisler")->fetch(PDO::FETCH_ASSOC);
    if ($enumCheck && stripos($enumCheck['Create Table'], "'taslak'") === false) {
        $db->exec("ALTER TABLE siparisler MODIFY durum ENUM('bekliyor','hazirlaniyor','tamamlandi','iptal','taslak') NOT NULL DEFAULT 'taslak'");
    }

    $siparisNotColumn =$db->query("SHOW COLUMNS FROM siparisler LIKE 'siparis_notu'");
    if ($siparisNotColumn->rowCount() == 0) {$db->exec("ALTER TABLE siparisler ADD COLUMN siparis_notu TEXT NULL AFTER bagis_tutari");
    }

    $urunNotColumn =$db->query("SHOW COLUMNS FROM siparis_detay LIKE 'notlar'");
    if ($urunNotColumn->rowCount() == 0) {$db->exec("ALTER TABLE siparis_detay ADD COLUMN notlar TEXT NULL AFTER birim_fiyat");
    }
    
    
    $silinikColumn =$db->query("SHOW COLUMNS FROM urunler LIKE 'silindi'");
    if ($silinikColumn->rowCount() == 0) {$db->exec("ALTER TABLE urunler ADD COLUMN silindi TINYINT(1) NOT NULL DEFAULT 0");
    }
} catch (PDOException $e) {
    die("Veritabanı bağlantı hatası oluştu. Lütfen yöneticinizle iletişime geçin.");
}
?>