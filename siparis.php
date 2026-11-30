<?php
require_once 'db.php';
require_once 'auth.php';

$hata_mesaji = '';

// Masaları Çek
$masalar = $db->query("SELECT * FROM masalar ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
$masa_id = intval($_GET['masa_id'] ?? 0);

// Kasa (nakit) modu YALNIZCA personelin masalar.php içindeki "Kasadan Nakit Sipariş" butonundan (?mod=kasa) açılır.
// Müşteri QR okuttuğunda (mod=musteri veya parametresiz) yalnızca Kartla Ödeme sistemi açılır.
$mod = (($_GET['mod'] ?? '') === 'kasa' && !empty($_SESSION['personel_logged_in'])) ? 'kasa' : 'musteri';

$secili_masa = null;
foreach ($masalar as $m) {
    if (intval($m['id']) === $masa_id) {
        $secili_masa = $m;
        break;
    }
}

$masa_secim_ekrani = ($secili_masa === null);

function siparisUrunGorsel($u) {
    if (!empty($u['resim'])) {
        if (strpos($u['resim'], 'http://') === 0 || strpos($u['resim'], 'https://') === 0) {
            return $u['resim'];
        }
        if (file_exists('uploads/' . $u['resim'])) {
            return 'uploads/' . $u['resim'];
        }
    }
    return 'https://images.unsplash.com/photo-1555939594-58d7cb561ad1?auto=format&fit=crop&w=500&q=80';
}

function urunSecenekleriniGetir($u) {
    foreach (['secenekler', 'ozellikler', 'opsiyonlar'] as $col) {
        if (!empty($u[$col])) {
            $parcalar = array_filter(array_map('trim', explode(',', $u[$col])));
            if (!empty($parcalar)) {
                return array_values($parcalar);
            }
        }
    }

    $ad  = mb_strtolower($u['urun_adi'] ?? '', 'UTF-8');
    $kat = mb_strtolower($u['kategori_adi'] ?? '', 'UTF-8');

    if (mb_strpos($ad, 'kelle') !== false || mb_strpos($ad, 'paça') !== false || mb_strpos($ad, 'işkembe') !== false) {
        return ['Sarımsaklı & Sirkeli', 'Bol Limonlu', 'Pul Biberli', 'Kruton Ekmekli', 'Ekmeksiz'];
    }
    if (mb_strpos($kat, 'çorba') !== false || mb_strpos($ad, 'çorba') !== false) {
        return ['Limonlu', 'Kruton Ekmekli', 'Pul Biberli', 'Tereyağ Soslu', 'Ekmeksiz'];
    }
    if (mb_strpos($kat, 'kebap') !== false || mb_strpos($kat, 'ızgara') !== false || mb_strpos($ad, 'kebap') !== false || mb_strpos($ad, 'köfte') !== false) {
        return ['Acılı', 'Acısız', 'Soğansız', 'Ekstra Lavaş', 'İyi Pişmiş', 'Az Pişmiş'];
    }
    if (mb_strpos($ad, 'burger') !== false) {
        return ['Soğansız', 'Turşusuz', 'Domatessiz', 'Ketçap & Mayonez', 'Acı Soslu'];
    }
    if (mb_strpos($kat, 'pide') !== false || mb_strpos($kat, 'lahmacun') !== false || mb_strpos($ad, 'pide') !== false || mb_strpos($ad, 'lahmacun') !== false) {
        return ['Acılı', 'Acısız', 'Soğansız', 'Bol Yeşillikli', 'Limonlu', 'Kaşarlı Kenar'];
    }
    if (mb_strpos($kat, 'tava') !== false || mb_strpos($kat, 'spesiyal') !== false || mb_strpos($kat, 'ana yemek') !== false) {
        return ['Acılı', 'Acısız', 'Soğansız', 'Sarımsaksız', 'Pilav Üstü'];
    }
    if (mb_strpos($kat, 'salata') !== false || mb_strpos($kat, 'meze') !== false || mb_strpos($ad, 'salata') !== false) {
        return ['Nar Ekşili', 'Zeytinyağı & Limon', 'Soğansız', 'Sossuz'];
    }
    if (mb_strpos($kat, 'tatlı') !== false || mb_strpos($ad, 'künefe') !== false || mb_strpos($ad, 'baklava') !== false || mb_strpos($ad, 'sütlaç') !== false) {
        return ['Kaymaklı', 'Dondurmalı', 'Bol Fıstıklı', 'Sade'];
    }
    if (mb_strpos($kat, 'içecek') !== false || mb_strpos($ad, 'ayran') !== false || mb_strpos($ad, 'kola') !== false || mb_strpos($ad, 'su') !== false || mb_strpos($ad, 'çay') !== false) {
        return ['Soğuk', 'Buzlu', 'Buzsuz', 'Pipetli'];
    }

    return ['Standart', 'Acılı', 'Acısız', 'Soğansız'];
}

// =========================================================================
// PEŞİN ÖDEME (MÜŞTERİ: KARTLA | KASA GARSON: NAKİT), STOK DÜŞÜMÜ & FİŞ
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['siparis_tamamla'])) {
    $post_masa_id  = intval($_POST['masa_id'] ?? 0);
    $post_mod      = (($_POST['mod'] ?? '') === 'kasa' && !empty($_SESSION['personel_logged_in'])) ? 'kasa' : 'musteri';
    $sepet_json    = $_POST['sepet_json'] ?? '[]';
    $bagis_tutari  = max(0, round(floatval($_POST['bagis_tutari'] ?? 0), 2));
    $siparis_notu  = trim($_POST['siparis_notu'] ?? '');
    $sepet_verisi  = json_decode($sepet_json, true);

    if ($post_masa_id <= 0 || !is_array($sepet_verisi) || empty($sepet_verisi)) {
        $hata_mesaji = "Sepetiniz boş veya geçersiz masa seçildi.";
    } else {
        try {
            if ($post_mod === 'musteri') {
                $kart_sahibi = trim($_POST['kart_sahibi'] ?? '');
                $kart_no     = preg_replace('/\D+/', '', $_POST['kart_no'] ?? '');
                $kart_skt    = trim($_POST['kart_skt'] ?? '');
                $kart_cvv    = preg_replace('/\D+/', '', $_POST['kart_cvv'] ?? '');

                if (mb_strlen($kart_sahibi, 'UTF-8') < 3 || strlen($kart_no) < 16 || strlen($kart_skt) < 5 || strlen($kart_cvv) < 3) {
                    throw new Exception("Müşteri QR siparişlerinde ödeme yalnızca kart ile yapılabilir. Lütfen kart bilgilerini eksiksiz girin.");
                }
            }

            $db->beginTransaction();

            $siparisCols = $db->query("SHOW COLUMNS FROM siparisler")->fetchAll(PDO::FETCH_COLUMN);
            $detayCols   = $db->query("SHOW COLUMNS FROM siparis_detay")->fetchAll(PDO::FETCH_COLUMN);

            $toplam_istenen_adet = [];
            foreach ($sepet_verisi as $item) {
                $uid  = intval($item['id'] ?? 0);
                $adet = intval($item['adet'] ?? 0);
                if ($uid > 0 && $adet > 0) {
                    $toplam_istenen_adet[$uid] = ($toplam_istenen_adet[$uid] ?? 0) + $adet;
                }
            }

            if (empty($toplam_istenen_adet)) {
                throw new Exception("Geçerli sipariş kalemi bulunamadı.");
            }

            $u_stmt         = $db->prepare("SELECT id, urun_adi, fiyat, stok_miktari FROM urunler WHERE id = ? AND silindi = 0 LIMIT 1");
            $stok_dus_stmt  = $db->prepare("UPDATE urunler SET stok_miktari = stok_miktari - ? WHERE id = ? AND stok_miktari >= ?");
            $urun_bilgileri = [];

            foreach ($toplam_istenen_adet as $uid => $top_adet) {
                $u_stmt->execute([$uid]);
                $urun = $u_stmt->fetch(PDO::FETCH_ASSOC);

                if (!$urun) {
                    throw new Exception("Sepetteki bir ürün artık menüde bulunmuyor.");
                }
                if (intval($urun['stok_miktari']) < $top_adet) {
                    throw new Exception("'" . $urun['urun_adi'] . "' için yeterli stok kalmadı.");
                }

                $stok_dus_stmt->execute([$top_adet, $uid, $top_adet]);
                if ($stok_dus_stmt->rowCount() === 0) {
                    throw new Exception("'" . $urun['urun_adi'] . "' stoğu az önce tükendi.");
                }

                $urun_bilgileri[$uid] = $urun;
            }

            $yemek_toplami = 0.0;
            $dogrulanmis_kalemler = [];

            foreach ($sepet_verisi as $item) {
                $uid  = intval($item['id'] ?? 0);
                $adet = intval($item['adet'] ?? 0);
                $not  = trim($item['not'] ?? '');

                if ($uid <= 0 || $adet <= 0 || !isset($urun_bilgileri[$uid])) {
                    continue;
                }

                $birim_fiyat = floatval($urun_bilgileri[$uid]['fiyat']);
                $yemek_toplami += ($birim_fiyat * $adet);

                $dogrulanmis_kalemler[] = [
                    'urun_id'     => $uid,
                    'adet'        => $adet,
                    'birim_fiyat' => $birim_fiyat,
                    'not'         => $not
                ];
            }

            $yemek_toplami = round($yemek_toplami, 2);

            // Gönüllü bağış / destek tutarı sipariş tutarından fazla olamaz
            if ($bagis_tutari > $yemek_toplami) {
                throw new Exception("Destek tutarı sipariş tutarından (" . number_format($yemek_toplami, 2, ',', '.') . " ₺) fazla olamaz.");
            }

            // 1. Sipariş kaydını oluştur
            $ins_fields = ['masa_id', 'toplam_tutar', 'durum'];
            $ins_values = [$post_masa_id, $yemek_toplami, 'bekliyor'];

            if (in_array('bagis_tutari', $siparisCols, true)) {
                $ins_fields[] = 'bagis_tutari';
                $ins_values[] = $bagis_tutari;
            }
            if (in_array('siparis_notu', $siparisCols, true)) {
                $ins_fields[] = 'siparis_notu';
                $ins_values[] = $siparis_notu;
            }

            $placeholders = implode(', ', array_fill(0, count($ins_fields), '?'));
            $sql_siparis = "INSERT INTO siparisler (" . implode(', ', $ins_fields) . ") VALUES ($placeholders)";
            $db->prepare($sql_siparis)->execute($ins_values);
            $yeni_siparis_id = intval($db->lastInsertId());

            // 2. Sipariş detay kalemlerini ekle
            foreach ($dogrulanmis_kalemler as $dk) {
                $d_fields = ['siparis_id', 'urun_id', 'adet'];
                $d_values = [$yeni_siparis_id, $dk['urun_id'], $dk['adet']];

                if (in_array('birim_fiyat', $detayCols, true)) {
                    $d_fields[] = 'birim_fiyat';
                    $d_values[] = $dk['birim_fiyat'];
                } elseif (in_array('fiyat', $detayCols, true)) {
                    $d_fields[] = 'fiyat';
                    $d_values[] = $dk['birim_fiyat'];
                }

                if (in_array('notlar', $detayCols, true)) {
                    $d_fields[] = 'notlar';
                    $d_values[] = $dk['not'];
                }

                $d_ph = implode(', ', array_fill(0, count($d_fields), '?'));
                $db->prepare("INSERT INTO siparis_detay (" . implode(', ', $d_fields) . ") VALUES ($d_ph)")->execute($d_values);
            }

            // 3. Masayı 'dolu' yap
            $db->prepare("UPDATE masalar SET durum = 'dolu' WHERE id = ?")->execute([$post_masa_id]);

            // 4. Kasaya restoran gelirini ve gönüllü bağışı ayrı ayrı ekle
            $db->prepare("UPDATE kasa SET toplam_restoran_bakiye = toplam_restoran_bakiye + ?, toplam_bagis_bakiye = toplam_bagis_bakiye + ? WHERE id = 1")
               ->execute([$yemek_toplami, $bagis_tutari]);

            $db->commit();

            $_SESSION['son_fis_id'] = $yeni_siparis_id;
            $kaynak = ($post_mod === 'kasa') ? 'masalar' : 'musteri';

            header("Location: fis.php?id=" . $yeni_siparis_id . "&kaynak=" . $kaynak);
            exit;

        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $hata_mesaji = $e->getMessage();
        }
    }
}

// Kategoriler ve Aktif Ürünler
$kategoriler = $db->query("SELECT * FROM kategoriler ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
$urunler = $db->query("SELECT u.*, k.kategori_adi 
                       FROM urunler u 
                       LEFT JOIN kategoriler k ON u.kategori_id = k.id 
                       WHERE u.silindi = 0 
                       ORDER BY u.kategori_id ASC, u.id ASC")->fetchAll(PDO::FETCH_ASSOC);

// Ürünleri kategorilere göre grupla
$kategorili_urunler = [];
foreach ($kategoriler as $k) {
    $kid = intval($k['id']);
    $kategorili_urunler[$kid] = [
        'id'      => $kid,
        'ad'      => $k['kategori_adi'],
        'urunler' => []
    ];
}
foreach ($urunler as $u) {
    $kid = intval($u['kategori_id']);
    if (!isset($kategorili_urunler[$kid])) {
        $kategorili_urunler[$kid] = [
            'id'      => $kid,
            'ad'      => $u['kategori_adi'] ?? 'Diğer',
            'urunler' => []
        ];
    }
    $kategorili_urunler[$kid]['urunler'][] = $u;
}
$kategorili_urunler = array_filter($kategorili_urunler, fn($g) => !empty($g['urunler']));

// Kasa bağış bakiyesi
$kasa_bilgi = $db->query("SELECT toplam_bagis_bakiye FROM kasa WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
$havuz_bagis = floatval($kasa_bilgi['toplam_bagis_bakiye'] ?? 0);

// Ürün değerlendirme ortalamaları (Müşteri Favorisi rozeti için)
$puan_haritasi = [];
try {
    $db->exec("CREATE TABLE IF NOT EXISTS urun_degerlendirmeleri (
        id INT AUTO_INCREMENT PRIMARY KEY,
        siparis_id INT NOT NULL,
        urun_id INT NOT NULL,
        puan TINYINT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_siparis_urun (siparis_id, urun_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $p_rows = $db->query("SELECT urun_id, ROUND(AVG(puan), 1) AS ort_puan, COUNT(*) AS oy_sayisi 
                          FROM urun_degerlendirmeleri 
                          GROUP BY urun_id")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($p_rows as $pr) {
        $puan_haritasi[intval($pr['urun_id'])] = [
            'ort'  => floatval($pr['ort_puan']),
            'adet' => intval($pr['oy_sayisi'])
        ];
    }
} catch (Exception $e) {
    $puan_haritasi = [];
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>RestoPlus | Dijital QR Menü & Sipariş</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --rp-dark: #1c1917;
            --rp-dark-2: #292524;
            --rp-accent: #f97316;
            --rp-accent-hover: #ea580c;
            --rp-bg: #fafaf9;
            --rp-card: #ffffff;
            --rp-text: #1c1917;
            --rp-muted: #78716c;
            --rp-green: #10b981;
            --rp-warm-border: #f5ebe0;
        }
        body, button, input, select, textarea {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }
        body {
            background-color: var(--rp-bg);
            background-image: radial-gradient(circle at 12% 0%, rgba(251, 146, 60, 0.065) 0%, transparent 42%),
                              radial-gradient(circle at 88% 18%, rgba(253, 186, 116, 0.075) 0%, transparent 45%);
            color: var(--rp-text);
            font-weight: 400;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            letter-spacing: -0.01em;
            font-variant-numeric: tabular-nums;
            padding-bottom: calc(96px + env(safe-area-inset-bottom));
        }
        .fw-extrabold { font-weight: 800 !important; }
        .prod-price-val { font-weight: 800; color: #1c1917; letter-spacing: -0.02em; }
        .cat-section-title { font-weight: 700; color: #1c1917; letter-spacing: -0.02em; }
        .prod-title-text { font-weight: 600; color: #1c1917; }
        .warm-accent-text { color: #ea580c !important; }

        /* Üst Sıcak Vitrin Header */
        .menu-hero {
            background: radial-gradient(circle at 90% 10%, rgba(249, 115, 22, 0.13) 0%, transparent 50%),
                        linear-gradient(180deg, #ffffff 0%, #fffaf5 100%);
            color: #1c1917;
            border-bottom: 1px solid #fed7aa;
            border-radius: 0 0 24px 24px;
            padding: calc(10px + env(safe-area-inset-top)) 0 14px 0;
            box-shadow: 0 8px 24px rgba(234, 88, 12, 0.05);
            margin-bottom: 14px;
        }
        .menu-hero .text-white-50 {
            color: #78716c !important;
        }
        .brand-logo-box {
            width: 40px;
            height: 40px;
            border-radius: 13px;
            background: linear-gradient(135deg, #f97316, #ea580c);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 18px rgba(249, 115, 22, 0.25);
            flex-shrink: 0;
        }
        .masa-pill {
            background: #fff7ed;
            border: 1px solid #fed7aa;
            border-radius: 50px;
            padding: 5px 12px;
            font-size: 0.78rem;
            font-weight: 700;
            color: #9a3412;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .staff-btn {
            background: #ffffff;
            border: 1px solid #e7e5e4;
            color: #57534e;
            border-radius: 50px;
            padding: 5px 12px;
            font-size: 0.76rem;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
        }
        .staff-btn:hover {
            background: #fff7ed;
            border-color: var(--rp-accent);
            color: #ea580c;
        }

        /* Arama Kutusu Sıcak Vitrin Stili */
        #menuSearchInput {
            background-color: #ffffff;
            border: 1.5px solid #efe6dc !important;
            color: #1c1917;
            font-weight: 500;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        #menuSearchInput::placeholder {
            color: #a8a29e;
            font-weight: 400;
        }
        #menuSearchInput:focus {
            border-color: #fb923c !important;
            box-shadow: 0 0 0 4px rgba(249, 115, 22, 0.11) !important;
        }

        /* Sabit Kategori Çubuğu (Kaydırılabilir Yatay Hap Menü) */
        .sticky-cat-bar {
            position: sticky;
            top: env(safe-area-inset-top);
            z-index: 1015;
            background: rgba(250, 250, 249, 0.94);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            padding: 8px 0 8px 0;
            margin-bottom: 12px;
            border-bottom: 1px solid #ece6df;
        }
        .cat-scroll {
            display: flex;
            gap: 8px;
            overflow-x: auto;
            padding: 2px 2px 4px 2px;
            scrollbar-width: none;
            -webkit-overflow-scrolling: touch;
        }
        .cat-scroll::-webkit-scrollbar { display: none; }
        .cat-pill {
            border: 1px solid #e7e5e4;
            background: #ffffff;
            color: #57534e;
            border-radius: 50px;
            padding: 7px 15px;
            font-size: 0.8rem;
            font-weight: 600;
            white-space: nowrap;
            cursor: pointer;
            box-shadow: 0 2px 6px rgba(28, 25, 23, 0.03);
            transition: all 0.2s ease;
        }
        .cat-pill:hover {
            background: #fff7ed;
            color: #ea580c;
            border-color: #fed7aa;
        }
        .cat-pill.active {
            background: linear-gradient(135deg, #f97316, #ea580c);
            color: #ffffff;
            font-weight: 700;
            border-color: #ea580c;
            box-shadow: 0 6px 14px rgba(249, 115, 22, 0.24);
        }

        /* Kategori Bölüm Başlıkları */
        .category-section {
            scroll-margin-top: 66px;
        }
        .cat-section-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 12px;
            padding-bottom: 7px;
            border-bottom: 1.5px solid #efe7de;
        }
        .cat-section-dot {
            width: 9px;
            height: 9px;
            border-radius: 50%;
            background: linear-gradient(135deg, #f97316, #ea580c);
            box-shadow: 0 0 0 4px rgba(249, 115, 22, 0.14);
            flex-shrink: 0;
        }

        /* Yüksek Çözünürlüklü Vitrin Ürün Kartları */
        .prod-card {
            background: #ffffff;
            border-radius: 20px;
            border: 1px solid #efe7de;
            overflow: hidden;
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            box-shadow: 0 6px 18px rgba(28, 25, 23, 0.04);
            transition: transform 0.22s ease, box-shadow 0.22s ease, border-color 0.22s ease;
            cursor: pointer;
        }
        .prod-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 24px rgba(234, 88, 12, 0.1);
            border-color: #fdba74;
        }
        .prod-card:active {
            transform: scale(0.985);
        }
        .prod-card.tukendi {
            opacity: 0.65;
            cursor: default;
        }
        .prod-img-wrap {
            position: relative;
            height: 164px;
            background: linear-gradient(135deg, #fff7ed, #ffedd5);
            overflow: hidden;
        }
        .prod-img-wrap::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(28, 25, 23, 0.02) 0%, transparent 50%, rgba(28, 25, 23, 0.14) 100%);
            pointer-events: none;
        }
        .prod-img-wrap img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.35s ease;
        }
        .prod-card:hover .prod-img-wrap img {
            transform: scale(1.04);
        }
        .prod-in-cart-badge {
            position: absolute;
            z-index: 1;
            top: 9px;
            right: 9px;
            background: #059669;
            color: #ffffff;
            font-size: 0.68rem;
            font-weight: 700;
            padding: 3px 9px;
            border-radius: 50px;
            box-shadow: 0 4px 10px rgba(5, 150, 105, 0.3);
            display: none;
        }
        .prod-stock-badge {
            position: absolute;
            z-index: 1;
            bottom: 9px;
            right: 9px;
            font-size: 0.68rem;
            font-weight: 700;
            padding: 3px 9px;
            border-radius: 50px;
        }
        .prod-fav-badge {
            position: absolute;
            z-index: 1;
            bottom: 9px;
            left: 9px;
            background: rgba(28, 25, 23, 0.86);
            backdrop-filter: blur(6px);
            color: #fbbf24;
            border: 1px solid rgba(251, 191, 36, 0.4);
            font-size: 0.65rem;
            font-weight: 700;
            padding: 3px 8px;
            border-radius: 50px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .prod-title-text {
            font-size: 0.91rem;
            line-height: 1.32;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .btn-add-option {
            background: #fff7ed;
            color: #ea580c;
            border: 1px solid #fed7aa;
            border-radius: 50px;
            padding: 6px 12px;
            font-size: 0.76rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            transition: all 0.15s;
        }
        .prod-card:hover .btn-add-option {
            background: var(--rp-accent);
            border-color: var(--rp-accent);
            color: #ffffff;
        }

        /* Ürün Seçenekleri Modalı Chip Tasarımı (Sıcak Taş Harmonisi) */
        .option-chip {
            border: 1.5px solid #e7e5e4;
            background: #fafaf9;
            color: #44403c;
            border-radius: 50px;
            padding: 7px 14px;
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.15s;
            user-select: none;
        }
        .option-chip.selected {
            background: #fff7ed;
            border-color: #f97316;
            color: #c2410c;
            font-weight: 700;
            box-shadow: 0 3px 10px rgba(249, 115, 22, 0.14);
        }

        .qty-control {
            display: inline-flex;
            align-items: center;
            background: #f5f5f4;
            border: 1px solid #e7e5e4;
            border-radius: 50px;
            padding: 2px;
            gap: 7px;
        }
        .qty-btn {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            border: none;
            background: #ffffff;
            color: #1c1917;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 5px rgba(28, 25, 23, 0.08);
            transition: all 0.15s;
        }
        .qty-btn.plus {
            background: var(--rp-accent);
            color: #ffffff;
        }

        /* Masaüstü Sağ Sepet Kartı */
        @media (min-width: 992px) {
            .cart-offcanvas-panel {
                position: sticky !important;
                top: 14px !important;
                transform: none !important;
                visibility: visible !important;
                width: 100% !important;
                height: auto !important;
                border: 1px solid #efe7de !important;
                border-radius: 22px !important;
                background: #ffffff !important;
                box-shadow: 0 10px 28px rgba(28, 25, 23, 0.05) !important;
                z-index: 1 !important;
            }
            .cart-offcanvas-panel .offcanvas-body {
                padding: 18px !important;
                overflow: visible !important;
            }
        }

        /* iPhone 13 & Mobil Ekran Duruşu (< 992px) */
        @media (max-width: 991.98px) {
            .prod-img-wrap {
                height: 132px;
            }
            .prod-card {
                border-radius: 18px;
            }
            .prod-card-body {
                padding: 9px 10px 4px 10px !important;
            }
            .prod-card-footer {
                padding: 4px 10px 10px 10px !important;
                gap: 4px !important;
            }
            .prod-title-text {
                font-size: 0.84rem;
                line-height: 1.28;
            }
            .prod-price-val {
                font-size: 0.88rem !important;
            }
            .btn-add-option {
                padding: 5px 10px;
                font-size: 0.72rem;
            }
            .btn-add-label {
                display: none;
            }
            .menu-hero {
                padding: calc(8px + env(safe-area-inset-top)) 0 11px 0;
                margin-bottom: 10px;
                border-radius: 0 0 20px 20px;
            }
            .menu-hero .fs-4 {
                font-size: 1.2rem !important;
            }
            .brand-logo-box {
                width: 36px;
                height: 36px;
                border-radius: 11px;
            }
            .masa-pill, .staff-btn {
                padding: 4px 10px;
                font-size: 0.72rem;
            }
            .cart-offcanvas-panel.offcanvas-bottom {
                height: 86vh !important;
                max-height: 86vh !important;
                border-radius: 24px 24px 0 0 !important;
                border: none !important;
                background: #fafaf9 !important;
                box-shadow: 0 -14px 40px rgba(28, 25, 23, 0.24) !important;
                display: flex !important;
                flex-direction: column !important;
            }
            .cart-offcanvas-panel .offcanvas-body {
                flex: 1 1 auto !important;
                overflow-y: auto !important;
                -webkit-overflow-scrolling: touch;
                padding: 14px 16px 18px 16px !important;
            }
            .mobile-cart-sticky-footer {
                position: sticky;
                bottom: 0;
                background: rgba(250, 250, 249, 0.97);
                backdrop-filter: blur(8px);
                border-top: 1px solid #e7e5e4;
                padding: 10px 16px calc(12px + env(safe-area-inset-bottom)) 16px;
                z-index: 5;
                flex-shrink: 0;
            }
            #cartItemsContainer {
                flex-shrink: 0 !important;
                max-height: none !important;
                overflow-y: visible !important;
            }
            .mobile-drawer-handle {
                width: 40px;
                height: 4px;
                border-radius: 50px;
                background: #d6d3d1;
                margin: 9px auto 2px auto;
                flex-shrink: 0;
            }
        }

        /* Sepet İçi Öneri Kutusu ("Yanına İyi Gider" - Yan Yana Kompakt Düzen) */
        .cart-upsell-box {
            background: #fff7ed;
            border: 1px solid #fed7aa;
            border-radius: 14px;
            padding: 9px 10px;
        }
        .upsell-grid-two {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 6px;
        }
        .upsell-item-row {
            background: #ffffff;
            border: 1px solid #ffedd5;
            border-radius: 10px;
            padding: 6px 8px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            min-width: 0;
        }

        .donation-card {
            background: linear-gradient(135deg, #ecfdf5 0%, #f0fdf4 100%);
            border: 1.5px dashed #10b981;
            border-radius: 14px;
            padding: 11px 12px;
        }
        .round-opt-btn {
            border: 1.5px solid #a7f3d0;
            background: #ffffff;
            color: #065f46;
            border-radius: 11px;
            padding: 6px 7px;
            font-size: 0.74rem;
            font-weight: 800;
            transition: all 0.15s;
            flex: 1;
        }
        .round-opt-btn.active {
            background: #059669;
            border-color: #059669;
            color: #ffffff;
            box-shadow: 0 3px 8px rgba(5, 150, 105, 0.22);
        }
        .pay-submit-btn {
            background: linear-gradient(135deg, #f97316, #ea580c);
            color: #ffffff;
            border: none;
            border-radius: 14px;
            padding: 12px 16px;
            font-weight: 800;
            font-size: 0.91rem;
            width: 100%;
            box-shadow: 0 7px 18px rgba(249, 115, 22, 0.28);
            transition: all 0.2s;
        }
        .pay-submit-btn:hover:not(:disabled) {
            background: linear-gradient(135deg, #ea580c, #c2410c);
            transform: translateY(-1px);
        }
        .pay-submit-btn:disabled {
            background: #cbd5e1;
            box-shadow: none;
            cursor: not-allowed;
        }

        /* Kart Ödeme Modalı Kart Görseli */
        .virtual-card-banner {
            background: linear-gradient(135deg, #11151f 0%, #262e42 100%);
            color: #ffffff;
            border-radius: 16px;
            padding: 16px 18px;
            position: relative;
            overflow: hidden;
            box-shadow: 0 10px 24px rgba(17, 21, 31, 0.22);
        }
        .virtual-card-banner::after {
            content: '';
            position: absolute;
            right: -25px;
            top: -25px;
            width: 110px;
            height: 110px;
            border-radius: 50%;
            background: rgba(249, 115, 22, 0.22);
        }
        .live-card-preview-strip {
            margin-top: 12px;
            padding-top: 10px;
            border-top: 1px solid rgba(255, 255, 255, 0.14);
            position: relative;
            z-index: 1;
        }
        .live-card-num-text {
            font-family: 'Courier New', monospace;
            letter-spacing: 0.11em;
            font-size: 0.96rem;
            font-weight: 700;
            color: #f8fafc;
        }

        /* Mobil Alt Sabit Sepet Barı */
        .mobile-cart-bar {
            position: fixed;
            bottom: 14px;
            left: 14px;
            right: 14px;
            background: linear-gradient(135deg, #292524 0%, #1c1917 100%);
            border: 1px solid rgba(251, 146, 60, 0.35);
            color: #ffffff;
            border-radius: 20px;
            padding: 12px 18px;
            box-shadow: 0 14px 32px rgba(28, 25, 23, 0.28);
            z-index: 1030;
            display: flex;
            align-items: center;
            justify-content: space-between;
            cursor: pointer;
        }

        /* Masa Seçim Kartları */
        .table-pick-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 18px;
            padding: 18px;
            text-align: center;
            text-decoration: none;
            color: var(--rp-dark);
            display: block;
            transition: all 0.2s;
        }
        .table-pick-card:hover {
            border-color: var(--rp-accent);
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(249, 115, 22, 0.12);
        }
    </style>
</head>
<body>

<header class="menu-hero">
    <div class="container" style="max-width: 1240px;">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-3">
                <div class="brand-logo-box">
                    <svg width="23" height="23" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M4 15C4 10.5817 7.58172 7 12 7C16.4183 7 20 10.5817 20 15H4Z" fill="white"/>
                        <rect x="2.5" y="16.8" width="19" height="2.2" rx="1.1" fill="white"/>
                        <circle cx="12" cy="4.5" r="1.5" fill="white"/>
                        <circle cx="18.5" cy="6" r="4.2" fill="#11151F"/>
                        <path d="M18.5 4.2V7.8M16.7 6H20.3" stroke="#10B981" stroke-width="1.8" stroke-linecap="round"/>
                    </svg>
                </div>
                <div>
                    <div class="fw-extrabold fs-4 lh-1" style="letter-spacing: -0.03em;">
                        Resto<span style="color:#f97316;">Plus</span>
                    </div>
                    <small class="text-white-50 fw-semibold" style="font-size: 0.68rem; letter-spacing: 0.04em;">
                        <?php echo ($mod === 'kasa') ? 'KASA / GARSON NAKİT SİPARİŞ' : 'MÜŞTERİ QR MENÜ & KARTLA ÖDEME'; ?>
                    </small>
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge rounded-pill px-3 py-1 fw-bold d-none d-md-inline-flex align-items-center gap-1" style="background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; font-size: 0.72rem;">
                    <i class="fa-solid fa-hand-holding-heart text-success"></i>
                    <span>Biriken Bağış Havuzu: <?php echo number_format($havuz_bagis, 2, ',', '.'); ?> TL</span>
                </span>

                <?php if ($secili_masa): ?>
                    <span class="masa-pill">
                        <i class="fa-solid fa-chair text-warning"></i>
                        <span><?php echo htmlspecialchars($secili_masa['masa_no']); ?></span>
                    </span>
                <?php endif; ?>

                <?php if (!empty($_SESSION['son_fis_id'])): ?>
                    <a href="fis.php?id=<?php echo intval($_SESSION['son_fis_id']); ?>&kaynak=<?php echo $mod; ?>" class="staff-btn" style="background: #ecfdf5; border-color: #a7f3d0; color: #047857;">
                        <i class="fa-solid fa-receipt me-1"></i>Son Fişim (#<?php echo intval($_SESSION['son_fis_id']); ?>)
                    </a>
                <?php endif; ?>

                <?php if ($mod === 'kasa'): ?>
                    <a href="masalar.php" class="staff-btn">
                        <i class="fa-solid fa-table-cells-large text-warning me-1"></i>Panele Dön
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</header>

<div class="container" style="max-width: 1240px;">

    <?php if ($hata_mesaji !== ''): ?>
        <div class="alert alert-danger border-0 rounded-4 shadow-sm fw-bold small mb-3">
            <i class="fa-solid fa-circle-exclamation me-2"></i><?php echo htmlspecialchars($hata_mesaji); ?>
        </div>
    <?php endif; ?>

    <?php if ($masa_secim_ekrani): ?>
        <div class="bg-white rounded-4 border p-4 shadow-sm">
            <h5 class="fw-extrabold mb-1">Lütfen Oturduğunuz Masayı Seçin</h5>
            <p class="text-muted small mb-4">Masadaki QR kodu okuttuğunuzda bu ekran otomatik atlanır.</p>
            <div class="row g-3">
                <?php foreach ($masalar as $m): ?>
                    <div class="col-6 col-sm-4 col-md-3">
                        <a href="siparis.php?masa_id=<?php echo intval($m['id']); ?>&mod=musteri" class="table-pick-card">
                            <div class="fs-4 text-warning mb-1"><i class="fa-solid fa-utensils"></i></div>
                            <div class="fw-extrabold"><?php echo htmlspecialchars($m['masa_no']); ?></div>
                            <span class="badge rounded-pill mt-1 <?php echo ($m['durum'] === 'dolu') ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success'; ?>" style="font-size: 0.7rem;">
                                <?php echo ($m['durum'] === 'dolu') ? 'Dolu' : 'Müsait'; ?>
                            </span>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <!-- SOL: ARAMA, SABİT KATEGORİ ÇUBUĞU VE ALT ALTA KATEGORİ BÖLÜMLERİ -->
            <div class="col-lg-8">
                <div class="position-relative mb-2">
                    <i class="fa-solid fa-magnifying-glass text-muted position-absolute" style="left: 16px; top: 50%; transform: translateY(-50%);"></i>
                    <input type="text" id="menuSearchInput" class="form-control border-0 shadow-sm rounded-pill ps-5 py-2" style="height: 44px;" placeholder="Menüde yemek veya içecek ara..." onkeyup="filterMenu()">
                </div>

                <!-- Sabit Kategori Sekmeleri -->
                <div class="sticky-cat-bar">
                    <div class="cat-scroll" id="categoryPillsContainer">
                        <button type="button" class="cat-pill active" data-target="top" onclick="scrollToCategory('top', this)">Tümü</button>
                        <?php foreach ($kategorili_urunler as $kat): ?>
                            <button type="button" class="cat-pill" data-target="cat-sec-<?php echo $kat['id']; ?>" onclick="scrollToCategory('cat-sec-<?php echo $kat['id']; ?>', this)">
                                <?php echo htmlspecialchars($kat['ad']); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Alt Alta Akan Kategori Bölümleri -->
                <div id="allCategoriesWrapper">
                    <?php foreach ($kategorili_urunler as $kat): ?>
                        <section class="category-section mb-4" id="cat-sec-<?php echo $kat['id']; ?>">
                            <div class="cat-section-header">
                                <span class="cat-section-dot"></span>
                                <h5 class="cat-section-title mb-0" style="font-size: 1.06rem;">
                                    <?php echo htmlspecialchars($kat['ad']); ?>
                                </h5>
                                <span class="badge rounded-pill ms-auto" style="background: #f5f5f4; color: #78716c; border: 1px solid #e7e5e4; font-weight: 600; font-size: 0.71rem;">
                                    <?php echo count($kat['urunler']); ?> çeşit
                                </span>
                            </div>

                            <div class="row g-3">
                                <?php foreach ($kat['urunler'] as $u): 
                                    $uid     = intval($u['id']);
                                    $stok    = intval($u['stok_miktari']);
                                    $fiyat   = floatval($u['fiyat']);
                                    $tukendi = ($stok <= 0);
                                ?>
                                    <div class="col-6 col-md-4 menu-item-col" 
                                         data-name="<?php echo htmlspecialchars(mb_strtolower($u['urun_adi'] . ' ' . $kat['ad'], 'UTF-8')); ?>">
                                        <div class="prod-card <?php echo $tukendi ? 'tukendi' : ''; ?>" 
                                             <?php if (!$tukendi): ?>onclick="openProductModal(<?php echo $uid; ?>)"<?php endif; ?>>
                                            <div>
                                                <div class="prod-img-wrap">
                                                    <img src="<?php echo htmlspecialchars(siparisUrunGorsel($u)); ?>" alt="<?php echo htmlspecialchars($u['urun_adi']); ?>">
                                                    <span class="prod-in-cart-badge" id="card-badge-<?php echo $uid; ?>">Sepette: 0</span>
                                                    <?php if (isset($puan_haritasi[$uid]) && $puan_haritasi[$uid]['ort'] >= 4.0): ?>
                                                        <span class="prod-fav-badge">
                                                            <i class="fa-solid fa-star"></i><?php echo number_format($puan_haritasi[$uid]['ort'], 1, ',', '.'); ?> • Favori
                                                        </span>
                                                    <?php endif; ?>
                                                    <?php if ($tukendi): ?>
                                                        <span class="prod-stock-badge bg-danger text-white">Tükendi</span>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="p-3 pb-1 prod-card-body">
                                                    <h6 class="mb-0 prod-title-text">
                                                        <?php echo htmlspecialchars($u['urun_adi']); ?>
                                                    </h6>
                                                </div>
                                            </div>

                                            <div class="px-3 pb-3 pt-1 d-flex align-items-center justify-content-between gap-2 prod-card-footer">
                                                <span class="prod-price-val" style="font-size: 0.96rem;">
                                                    <?php echo number_format($fiyat, 2, ',', '.'); ?> <small style="color: #78716c; font-weight: 600;">₺</small>
                                                </span>

                                                <?php if (!$tukendi): ?>
                                                    <button type="button" class="btn-add-option" onclick="event.stopPropagation(); openProductModal(<?php echo $uid; ?>);">
                                                        <i class="fa-solid fa-plus"></i>
                                                        <span class="btn-add-label">Ekle</span>
                                                    </button>
                                                <?php else: ?>
                                                    <span class="badge rounded-pill px-2 py-1" style="background: #f5f5f4; color: #78716c; border: 1px solid #e7e5e4; font-weight: 600;">Tükendi</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- SAĞ SEPET PANELİ (TEMİZ TASARIM — KART EKRANI BUTONA BASINCA POPUP OLARAK AÇILIR) -->
            <div class="col-lg-4">
                <div class="offcanvas-lg offcanvas-bottom cart-offcanvas-panel" tabindex="-1" id="cartOffcanvasDrawer" aria-labelledby="cartDrawerLabel">
                    <div class="mobile-drawer-handle d-lg-none"></div>
                    <div class="offcanvas-header d-lg-none pb-2 border-bottom">
                        <h6 class="offcanvas-title fw-extrabold" id="cartDrawerLabel">
                            <i class="fa-solid fa-bag-shopping text-warning me-2"></i>Sipariş Sepetim
                        </h6>
                        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#cartOffcanvasDrawer" aria-label="Kapat"></button>
                    </div>

                    <div class="offcanvas-body d-flex flex-column gap-3">
                        <div class="d-none d-lg-flex justify-content-between align-items-center pb-2 border-bottom">
                            <h6 class="fw-extrabold mb-0" style="font-size: 0.98rem;">
                                <i class="fa-solid fa-bag-shopping text-warning me-2"></i>Sipariş Sepeti
                            </h6>
                            <span class="badge bg-dark rounded-pill px-3 py-1" style="font-size: 0.74rem;" id="cartCountBadge">0 Ürün</span>
                        </div>

                        <!-- Sepetteki Ürünler -->
                        <div id="cartItemsContainer" style="max-height: 200px; overflow-y: auto; flex-shrink: 0;">
                            <div class="text-center text-muted py-3 small">
                                <i class="fa-solid fa-utensils me-1 opacity-50"></i>
                                Menüden ürün ekleyerek siparişinizi oluşturun.
                            </div>
                        </div>

                        <div>
                            <input type="text" id="orderNoteInput" class="form-control form-control-sm bg-light border rounded-3 py-2" style="font-size: 0.78rem;" placeholder="Mutfak için sipariş notu (İsteğe bağlı)...">
                        </div>

                        <!-- Sepet İçi Akıllı Ürün Öneri Sistemi ("Yanına İyi Gider") -->
                        <div class="cart-upsell-box" id="cartUpsellBox">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="fw-extrabold text-dark" style="font-size: 0.76rem;">
                                    <i class="fa-solid fa-wand-magic-sparkles text-warning me-1"></i>Yanına İyi Gider
                                </span>
                                <span class="badge bg-warning text-dark rounded-pill" style="font-size: 0.63rem;">Tek Tıkla Ekle</span>
                            </div>
                            <div class="upsell-grid-two" id="cartUpsellList"></div>
                        </div>

                        <!-- Gönüllü Hesap Yuvarlama & Özel Destek Kutusu -->
                        <div class="donation-card">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="fw-extrabold text-success" style="font-size: 0.79rem;">
                                    <i class="fa-solid fa-hand-holding-heart me-1"></i>Gönüllü Para Üstü Yuvarlama
                                </span>
                                <span class="badge bg-success rounded-pill" style="font-size: 0.68rem;" id="donationAmountBadge">+0,00 ₺</span>
                            </div>
                            <small class="text-muted d-block mb-2" style="font-size: 0.71rem; line-height: 1.35;">
                                Hesabınızı yukarı yuvarlayarak sosyal destek havuzuna katkıda bulunabilirsiniz:
                            </small>
                            <div class="d-flex gap-1" id="roundOptionsContainer">
                                <button type="button" class="round-opt-btn active" onclick="setDonationMode('none', this)">Bağış Yok</button>
                                <button type="button" class="round-opt-btn" id="btnRound10" onclick="setDonationMode('round10', this)">Yuvarla</button>
                                <button type="button" class="round-opt-btn" id="btnCustomSupport" onclick="setDonationMode('custom', this)">+Destek</button>
                            </div>

                            <!-- +Destek Seçildiğinde Açılan Manuel Miktar Girişi (Maksimum Sipariş Tutarı Kadar) -->
                            <div id="customDonationWrapper" class="mt-2" style="display: none;">
                                <div class="input-group input-group-sm">
                                    <input type="number" id="customDonationInput" class="form-control bg-white border-success fw-bold text-dark" min="0" step="1" placeholder="Destek tutarı girin..." oninput="onCustomDonationInput(this)">
                                    <span class="input-group-text bg-success text-white border-success fw-bold">₺</span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mt-1">
                                    <small class="text-success fw-semibold" id="customDonationMaxHint" style="font-size: 0.68rem;">Maksimum destek: 0,00 ₺</small>
                                    <small class="text-danger fw-bold" id="customDonationWarn" style="font-size: 0.68rem; display: none;">Sipariş tutarını aşamaz!</small>
                                </div>
                            </div>
                        </div>

                        <!-- Tutar Özeti -->
                        <div class="rounded-4 px-3 py-2" style="background: #f5f5f4; border: 1px solid #e7e5e4; font-size: 0.81rem;">
                            <div class="d-flex justify-content-between mb-1" style="color: #78716c;">
                                <span>Yemek Ara Toplamı:</span>
                                <strong style="color: #1c1917; font-weight: 700;" id="foodSubtotalText">0,00 ₺</strong>
                            </div>
                            <div class="d-flex justify-content-between text-success mb-2">
                                <span>Gönüllü Bağış:</span>
                                <strong style="font-weight: 700;" id="donationText">0,00 ₺</strong>
                            </div>
                            <div class="d-flex justify-content-between align-items-baseline pt-2" style="border-top: 1px solid #e7e5e4;">
                                <span class="fw-extrabold" style="color: #1c1917; font-size: 0.78rem;">ÖDENECEK TOPLAM</span>
                                <span class="fw-extrabold fs-5" style="color: #1c1917;" id="grandTotalText">0,00 ₺</span>
                            </div>
                        </div>

                        <div class="mobile-cart-sticky-footer px-lg-0 py-lg-0 border-0 bg-transparent">
                            <form method="POST" id="checkoutForm" onsubmit="return prepareCheckoutSubmit();">
                                <input type="hidden" name="masa_id" value="<?php echo intval($secili_masa['id']); ?>">
                                <input type="hidden" name="mod" value="<?php echo htmlspecialchars($mod); ?>">
                                <input type="hidden" name="sepet_json" id="sepetJsonInput" value="[]">
                                <input type="hidden" name="bagis_tutari" id="bagisTutariInput" value="0">
                                <input type="hidden" name="siparis_notu" id="siparisNotuHidden" value="">

                                <?php if ($mod === 'kasa'): ?>
                                    <button type="submit" name="siparis_tamamla" id="submitOrderBtn" class="pay-submit-btn" disabled>
                                        <i class="fa-solid fa-cash-register me-2"></i>
                                        <span>Kasadan Nakit Tahsil Et & Fiş Kes</span>
                                    </button>
                                <?php else: ?>
                                    <button type="button" id="submitOrderBtn" class="pay-submit-btn" onclick="openCardPaymentModal()" disabled>
                                        <i class="fa-solid fa-credit-card me-2"></i>
                                        <span>Kartla Ödemeye Geç</span>
                                    </button>
                                <?php endif; ?>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if (!$masa_secim_ekrani): ?>
<!-- Mobil Alt Sabit Sepet Barı -->
<div class="mobile-cart-bar d-lg-none" style="bottom: calc(12px + env(safe-area-inset-bottom));" data-bs-toggle="offcanvas" data-bs-target="#cartOffcanvasDrawer" aria-controls="cartOffcanvasDrawer">
    <div>
        <div class="small" style="color: #d6d3d1; font-weight: 500;" id="mobileCartLabel">Sepetiniz boş</div>
        <div class="fw-extrabold fs-6" id="mobileCartTotal">0,00 ₺</div>
    </div>
    <span class="btn btn-sm rounded-pill px-3 py-2" style="background: #f97316; color: #ffffff; font-weight: 700;">
        Sepeti Aç <i class="fa-solid fa-chevron-up ms-1"></i>
    </span>
</div>
<?php endif; ?>

<!-- MÜŞTERİ QR KARTLA ÖDEME POPUP MODALI -->
<?php if ($mod === 'musteri' && !$masa_secim_ekrani): ?>
<div class="modal fade" id="cardPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
            <div class="modal-header border-0 pb-0 pt-3 px-4">
                <div>
                    <h5 class="modal-title fw-extrabold text-dark mb-0">
                        <i class="fa-solid fa-credit-card text-warning me-2"></i>Kart ile Ödeme
                    </h5>
                    <small class="text-muted">Müşteri QR siparişlerinde ödeme kart ile tamamlanır</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>

            <div class="modal-body p-4">
                <!-- Özet Kart Banner & Canlı Kart Önizlemesi -->
                <div class="virtual-card-banner mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="badge bg-warning text-dark fw-extrabold rounded-pill px-2 py-1" style="font-size: 0.68rem;">
                            <i class="fa-solid fa-chair me-1"></i><?php echo htmlspecialchars($secili_masa['masa_no']); ?>
                        </span>
                        <button type="button" onclick="fillDemoCard()" class="btn btn-sm btn-outline-light rounded-pill px-3 py-1 fw-bold" style="font-size: 0.72rem;">
                            <i class="fa-solid fa-wand-magic-sparkles text-warning me-1"></i>Hızlı Doldur
                        </button>
                    </div>
                    <div class="small text-white-50">Ödenecek Toplam Tutar</div>
                    <div class="fw-extrabold fs-3 lh-1 mt-1" id="modalPayGrandTotal">0,00 ₺</div>
                    <div class="small text-white-50 mt-2" id="modalPayBreakdown" style="font-size: 0.74rem;">
                        Yemek: 0,00 ₺ • Gönüllü Bağış: 0,00 ₺
                    </div>

                    <!-- Canlı Kart Bilgisi Önizleme Şeridi -->
                    <div class="live-card-preview-strip">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <div class="live-card-num-text" id="previewCardNumber">•••• •••• •••• ••••</div>
                            <span id="previewCardBrandIcon" class="d-inline-flex align-items-center">
                                <i class="fa-solid fa-credit-card text-white-50 fs-5"></i>
                            </span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center" style="font-size: 0.71rem;">
                            <span class="text-white-50 text-uppercase fw-bold text-truncate pe-2" id="previewCardHolder">KART SAHİBİ</span>
                            <span class="text-white-50 fw-bold flex-shrink-0" id="previewCardExpiry">AA/YY</span>
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark mb-1">Kart Üzerindeki İsim Soyisim</label>
                    <input type="text" id="cardHolderInput" form="checkoutForm" name="kart_sahibi" class="form-control bg-light border rounded-3 py-2 fw-semibold" placeholder="Örn: ALİ EFE ŞAHİN" oninput="updateLiveCardPreview()" required>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark mb-1">Kart Numarası</label>
                    <div class="position-relative">
                        <input type="text" id="cardNumberInput" form="checkoutForm" name="kart_no" inputmode="numeric" maxlength="19" class="form-control bg-light border rounded-3 py-2 fw-semibold pe-5" placeholder="0000 0000 0000 0000" oninput="formatCardNumber(this)" required>
                        <span id="inputCardBrandIcon" class="position-absolute d-inline-flex align-items-center" style="right: 14px; top: 50%; transform: translateY(-50%);">
                            <i class="fa-regular fa-credit-card text-muted fs-5"></i>
                        </span>
                    </div>
                </div>

                <div class="row g-2 mb-4">
                    <div class="col-6">
                        <label class="form-label small fw-bold text-dark mb-1">Son Kullanma (AA/YY)</label>
                        <input type="text" id="cardExpiryInput" form="checkoutForm" name="kart_skt" inputmode="numeric" maxlength="5" class="form-control bg-light border rounded-3 py-2 fw-semibold text-center" placeholder="AA/YY" oninput="formatCardExpiry(this)" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold text-dark mb-1">Güvenlik Kodu (CVV)</label>
                        <input type="password" id="cardCvvInput" form="checkoutForm" name="kart_cvv" inputmode="numeric" maxlength="3" class="form-control bg-light border rounded-3 py-2 fw-semibold text-center" placeholder="•••" required>
                    </div>
                </div>

                <button type="submit" form="checkoutForm" name="siparis_tamamla" class="pay-submit-btn py-3">
                    <i class="fa-solid fa-lock me-2"></i>
                    <span>Ödemeyi Onayla & Siparişi Gönder</span>
                </button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Ürüne Özel Seçenekler Modalı -->
<div class="modal fade" id="productOptionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
            <div style="height: 170px; position: relative; background: #fff7ed;">
                <img id="optModalImg" src="" alt="" style="width: 100%; height: 100%; object-fit: cover;">
                <button type="button" class="btn-close bg-white p-2 rounded-circle shadow-sm position-absolute" style="top: 14px; right: 14px; opacity: 1;" data-bs-dismiss="modal"></button>
                <span class="badge bg-dark rounded-pill px-3 py-1 position-absolute" style="bottom: 12px; left: 14px;" id="optModalCat">Kategori</span>
            </div>

            <div class="modal-body p-4">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                    <h5 class="fw-extrabold text-dark mb-0" id="optModalTitle">Ürün Adı</h5>
                    <span class="fw-extrabold fs-5 text-nowrap" style="color: #ea580c;" id="optModalPrice">0,00 ₺</span>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-extrabold text-dark mb-2">
                        <i class="fa-solid fa-sliders text-warning me-1"></i>Ürün Seçenekleri (İsteğe Bağlı)
                    </label>
                    <div class="d-flex flex-wrap gap-2" id="optModalChips"></div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted mb-1">Özel İstek / Not</label>
                    <input type="text" id="optModalCustomNote" class="form-control form-control-sm bg-light border rounded-3 py-2" placeholder="Örn: Az pişmiş, ekstra limon...">
                </div>

                <div class="d-flex align-items-center justify-content-between gap-3 pt-2 border-top">
                    <div class="qty-control py-1 px-2">
                        <button type="button" class="qty-btn" onclick="changeModalQty(-1)">−</button>
                        <span class="fw-extrabold px-2" id="optModalQty">1</span>
                        <button type="button" class="qty-btn plus" onclick="changeModalQty(1)">+</button>
                    </div>

                    <button type="button" class="pay-submit-btn flex-grow-1 py-2" onclick="confirmAddProductToCart()">
                        <i class="fa-solid fa-bag-shopping me-1"></i>
                        <span id="optModalAddBtnText">Sepete Ekle</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
const IS_CUSTOMER_MODE = <?php echo ($mod === 'musteri') ? 'true' : 'false'; ?>;
const URUNLER = <?php
    $js_urunler = [];
    foreach ($urunler as $u) {
        $js_urunler[intval($u['id'])] = [
            'id'         => intval($u['id']),
            'ad'         => $u['urun_adi'],
            'kategori'   => $u['kategori_adi'] ?? 'Menü',
            'fiyat'      => floatval($u['fiyat']),
            'stok'       => intval($u['stok_miktari']),
            'resim'      => siparisUrunGorsel($u),
            'secenekler' => urunSecenekleriniGetir($u)
        ];
    }
    echo json_encode($js_urunler, JSON_UNESCAPED_UNICODE);
?>;

let sepetKalemleri = [];
let donationMode = 'none';
let customDonationAmount = 0;
let sonOnerilenIds = [];

let aktifModalUrunId = null;
let aktifModalAdet = 1;
let seciliSecenekler = new Set();
let productModalInstance = null;
let cardModalInstance = null;

document.addEventListener('DOMContentLoaded', () => {
    const modalEl = document.getElementById('productOptionModal');
    if (modalEl) {
        productModalInstance = new bootstrap.Modal(modalEl);
    }
    const cardModalEl = document.getElementById('cardPaymentModal');
    if (cardModalEl) {
        cardModalInstance = new bootstrap.Modal(cardModalEl);
    }
    renderUpsellSuggestions();
});

function formatTL(val) {
    return val.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₺';
}

function escapeHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function shuffleArray(arr) {
    const copy = [...arr];
    for (let i = copy.length - 1; i > 0; i--) {
        const j = Math.floor(Math.random() * (i + 1));
        [copy[i], copy[j]] = [copy[j], copy[i]];
    }
    return copy;
}

// =========================================================================
// KATEGORİYE KAYDIRMA VE KAYDIRDIKÇA AKTİF KATEGORİYİ VURGULAMA
// =========================================================================
function scrollToCategory(targetId, btn) {
    document.querySelectorAll('.cat-pill').forEach(p => p.classList.remove('active'));
    btn.classList.add('active');

    if (targetId === 'top') {
        window.scrollTo({ top: 0, behavior: 'smooth' });
        return;
    }

    const sec = document.getElementById(targetId);
    if (sec) {
        sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

window.addEventListener('scroll', () => {
    const sections = document.querySelectorAll('.category-section');
    if (!sections.length) return;

    let currentId = 'top';
    const scrollPos = window.scrollY + 115;

    sections.forEach(sec => {
        if (sec.style.display !== 'none' && sec.offsetTop <= scrollPos) {
            currentId = sec.id;
        }
    });

    document.querySelectorAll('.cat-pill').forEach(pill => {
        const isMatch = (pill.getAttribute('data-target') === currentId);
        pill.classList.toggle('active', isMatch);
        if (isMatch) {
            pill.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });
        }
    });
}, { passive: true });

function filterMenu() {
    const q = (document.getElementById('menuSearchInput')?.value || '').toLowerCase().trim();
    document.querySelectorAll('.category-section').forEach(sec => {
        let visibleCount = 0;
        sec.querySelectorAll('.menu-item-col').forEach(col => {
            const name = col.getAttribute('data-name') || '';
            const match = (q === '' || name.includes(q));
            col.style.display = match ? '' : 'none';
            if (match) visibleCount++;
        });
        sec.style.display = (visibleCount > 0) ? '' : 'none';
    });
}

// =========================================================================
// AKILLI & ÇEŞİTLİ ÜRÜN ÖNERİ SİSTEMİ ("YANINA İYİ GİDER")
// =========================================================================
function getProductTotalInCart(uid) {
    return sepetKalemleri
        .filter(item => item.uid === uid)
        .reduce((sum, item) => sum + item.adet, 0);
}

function quickAddRecommended(uid) {
    const urun = URUNLER[uid];
    if (!urun || urun.stok <= 0) return;

    if (getProductTotalInCart(uid) + 1 > urun.stok) {
        alert('Bu ürün şu an daha fazla eklenemiyor.');
        return;
    }

    const key = uid + '::';
    const mevcut = sepetKalemleri.find(item => item.key === key);
    if (mevcut) {
        mevcut.adet += 1;
    } else {
        sepetKalemleri.push({ key: key, uid: uid, adet: 1, not: '' });
    }
    renderCart();
}

function renderUpsellSuggestions() {
    const box = document.getElementById('cartUpsellBox');
    const list = document.getElementById('cartUpsellList');
    if (!box || !list) return;

    const sepettekiIdler = new Set(sepetKalemleri.map(i => i.uid));
    const sepettekiUrunler = sepetKalemleri.map(i => URUNLER[i.uid]).filter(Boolean);

    const musaitUrunler = Object.values(URUNLER).filter(u => u.stok > 0 && !sepettekiIdler.has(u.id));
    if (musaitUrunler.length === 0) {
        box.style.display = 'none';
        return;
    }

    const hasKeyword = (keywords) => sepettekiUrunler.some(u => {
        const text = (u.kategori + ' ' + u.ad).toLowerCase();
        return keywords.some(kw => text.includes(kw));
    });

    const corbaVar  = hasKeyword(['çorba', 'kelle', 'paça', 'işkembe']);
    const anaVar    = hasKeyword(['kebap', 'ızgara', 'tava', 'spesiyal', 'pide', 'lahmacun', 'burger', 'köfte', 'döner', 'ana yemek']);
    const salataVar = hasKeyword(['salata', 'meze', 'ara sıcak']);
    const tatliVar  = hasKeyword(['tatlı', 'baklava', 'künefe', 'sütlaç', 'kadayıf']);
    const icecekVar = hasKeyword(['içecek', 'ayran', 'kola', 'şalgam', 'çay', 'kahve', 'su', 'gazoz', 'meyve suyu']);

    const kategoriGrubu = (u) => {
        const t = (u.kategori + ' ' + u.ad).toLowerCase();
        if (['içecek', 'ayran', 'kola', 'şalgam', 'çay', 'kahve', 'su', 'gazoz'].some(k => t.includes(k))) return 'icecek';
        if (['tatlı', 'baklava', 'künefe', 'sütlaç', 'kadayıf'].some(k => t.includes(k))) return 'tatli';
        if (['salata', 'meze', 'ara sıcak'].some(k => t.includes(k))) return 'salata';
        if (['çorba', 'kelle', 'paça', 'işkembe'].some(k => t.includes(k))) return 'corba';
        return 'ana';
    };

    // Sepetteki yemeklere göre mantıklı tamamlayıcı kategori sırası
    let hedefGruplar = [];
    if (sepettekiUrunler.length === 0) {
        hedefGruplar = shuffleArray(['corba', 'icecek', 'ana', 'tatli']);
    } else if (anaVar) {
        if (!icecekVar) hedefGruplar.push('icecek');
        if (!salataVar) hedefGruplar.push('salata');
        if (!tatliVar)  hedefGruplar.push('tatli');
    } else if (corbaVar) {
        if (!anaVar)    hedefGruplar.push('ana');
        if (!salataVar) hedefGruplar.push('salata');
        if (!icecekVar) hedefGruplar.push('icecek');
        if (!tatliVar)  hedefGruplar.push('tatli');
    } else if (tatliVar) {
        if (!icecekVar) hedefGruplar.push('icecek');
        if (!anaVar)    hedefGruplar.push('ana');
    } else if (icecekVar) {
        if (!anaVar)    hedefGruplar.push('ana');
        if (!tatliVar)  hedefGruplar.push('tatli');
        if (!salataVar) hedefGruplar.push('salata');
    } else {
        if (!icecekVar) hedefGruplar.push('icecek');
        if (!tatliVar)  hedefGruplar.push('tatli');
    }

    ['icecek', 'salata', 'tatli', 'ana', 'corba'].forEach(g => {
        if (!hedefGruplar.includes(g)) hedefGruplar.push(g);
    });

    const secilenler = [];

    // İki farklı tamamlayıcı kategoriden, bir önceki öneri çiftini tekrarlamadan rastgele seç
    for (const grup of hedefGruplar) {
        if (secilenler.length >= 2) break;
        const grupAdaylari = musaitUrunler.filter(u => kategoriGrubu(u) === grup && !secilenler.some(s => s.id === u.id));
        if (grupAdaylari.length === 0) continue;

        const yeniAdaylar = grupAdaylari.filter(u => !sonOnerilenIds.includes(u.id));
        const havuz = yeniAdaylar.length > 0 ? yeniAdaylar : grupAdaylari;
        secilenler.push(shuffleArray(havuz)[0]);
    }

    if (secilenler.length < 2) {
        const kalanlar = musaitUrunler.filter(u => !secilenler.some(s => s.id === u.id));
        const yeniKalanlar = kalanlar.filter(u => !sonOnerilenIds.includes(u.id));
        const havuz = shuffleArray(yeniKalanlar.length > 0 ? yeniKalanlar : kalanlar);
        for (const u of havuz) {
            if (secilenler.length >= 2) break;
            secilenler.push(u);
        }
    }

    sonOnerilenIds = secilenler.map(u => u.id);

    box.style.display = 'block';
    list.innerHTML = secilenler.map(u => `
        <div class="upsell-item-row">
            <div class="overflow-hidden" style="min-width: 0;">
                <div class="fw-bold text-dark text-truncate" style="font-size: 0.73rem; line-height: 1.2;" title="${escapeHtml(u.ad)}">${escapeHtml(u.ad)}</div>
                <small class="text-muted fw-semibold d-block text-truncate" style="font-size: 0.67rem; line-height: 1.15;">${formatTL(u.fiyat)}</small>
            </div>
            <button type="button" class="btn btn-sm btn-dark rounded-pill px-2 py-1 fw-bold text-nowrap flex-shrink-0" style="font-size: 0.68rem;" onclick="quickAddRecommended(${u.id})">
                + Ekle
            </button>
        </div>
    `).join('');
}

// =========================================================================
// ÜRÜNE ÖZEL SEÇENEKLER MODALI
// =========================================================================
function openProductModal(uid) {
    const urun = URUNLER[uid];
    if (!urun || urun.stok <= 0) return;

    const sepettekiAdet = getProductTotalInCart(uid);
    const kalanStok = urun.stok - sepettekiAdet;
    if (kalanStok <= 0) {
        alert('Bu ürün için sepete eklenebilecek maksimum adede ulaştınız.');
        return;
    }

    aktifModalUrunId = uid;
    aktifModalAdet = 1;
    seciliSecenekler.clear();

    document.getElementById('optModalImg').src = urun.resim;
    document.getElementById('optModalCat').innerText = urun.kategori;
    document.getElementById('optModalTitle').innerText = urun.ad;
    document.getElementById('optModalPrice').innerText = formatTL(urun.fiyat);
    document.getElementById('optModalCustomNote').value = '';
    document.getElementById('optModalQty').innerText = '1';

    const chipsContainer = document.getElementById('optModalChips');
    chipsContainer.innerHTML = '';
    (urun.secenekler || []).forEach(opt => {
        const chip = document.createElement('button');
        chip.type = 'button';
        chip.className = 'option-chip';
        chip.innerText = opt;
        chip.onclick = () => {
            if (seciliSecenekler.has(opt)) {
                seciliSecenekler.delete(opt);
                chip.classList.remove('selected');
            } else {
                seciliSecenekler.add(opt);
                chip.classList.add('selected');
            }
        };
        chipsContainer.appendChild(chip);
    });

    updateModalAddButton();
    if (productModalInstance) {
        productModalInstance.show();
    }
}

function changeModalQty(delta) {
    const urun = URUNLER[aktifModalUrunId];
    if (!urun) return;

    const kalanStok = urun.stok - getProductTotalInCart(aktifModalUrunId);
    const yeni = aktifModalAdet + delta;
    if (yeni < 1 || yeni > kalanStok) return;

    aktifModalAdet = yeni;
    document.getElementById('optModalQty').innerText = aktifModalAdet;
    updateModalAddButton();
}

function updateModalAddButton() {
    const urun = URUNLER[aktifModalUrunId];
    if (!urun) return;
    const toplam = urun.fiyat * aktifModalAdet;
    document.getElementById('optModalAddBtnText').innerText = 'Sepete Ekle • ' + formatTL(toplam);
}

function confirmAddProductToCart() {
    const urun = URUNLER[aktifModalUrunId];
    if (!urun) return;

    const kalanStok = urun.stok - getProductTotalInCart(aktifModalUrunId);
    if (aktifModalAdet > kalanStok) {
        alert('Yeterli stok bulunmuyor.');
        return;
    }

    const parcalar = Array.from(seciliSecenekler);
    const ozelNot = document.getElementById('optModalCustomNote').value.trim();
    if (ozelNot !== '') {
        parcalar.push(ozelNot);
    }
    const birlesikNot = parcalar.join(', ');
    const key = aktifModalUrunId + '::' + birlesikNot.toLowerCase();

    const mevcutSatir = sepetKalemleri.find(item => item.key === key);
    if (mevcutSatir) {
        mevcutSatir.adet += aktifModalAdet;
    } else {
        sepetKalemleri.push({
            key: key,
            uid: aktifModalUrunId,
            adet: aktifModalAdet,
            not: birlesikNot
        });
    }

    if (productModalInstance) {
        productModalInstance.hide();
    }
    renderCart();
}

function changeCartLineQty(index, delta) {
    const satir = sepetKalemleri[index];
    if (!satir) return;

    const urun = URUNLER[satir.uid];
    if (delta > 0) {
        const toplamUrunAdedi = getProductTotalInCart(satir.uid);
        if (toplamUrunAdedi + delta > urun.stok) {
            alert('Bu ürün için sepete eklenebilecek maksimum adede ulaştınız.');
            return;
        }
    }

    satir.adet += delta;
    if (satir.adet <= 0) {
        sepetKalemleri.splice(index, 1);
    }
    renderCart();
}

// =========================================================================
// BAĞIŞ YUVARLAMA, MANUEL +DESTEK (MAKS. SİPARİŞ TUTARI), KART MODALI & SEPET
// =========================================================================
function getFoodSubtotal() {
    return Number(
        sepetKalemleri
            .reduce((sum, satir) => sum + (URUNLER[satir.uid].fiyat * satir.adet), 0)
            .toFixed(2)
    );
}

function setDonationMode(mode, btn) {
    donationMode = mode;
    document.querySelectorAll('.round-opt-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');

    const customWrap = document.getElementById('customDonationWrapper');
    const customInput = document.getElementById('customDonationInput');
    if (customWrap) {
        if (mode === 'custom') {
            customWrap.style.display = 'block';
            if (customInput && !customInput.disabled) {
                customInput.focus();
            }
        } else {
            customWrap.style.display = 'none';
        }
    }

    renderCart();
}

function onCustomDonationInput(input) {
    const subtotal = getFoodSubtotal();
    const warnEl = document.getElementById('customDonationWarn');

    if (subtotal <= 0) {
        input.value = '';
        customDonationAmount = 0;
        if (warnEl) warnEl.style.display = 'none';
        updateTotalsUI(subtotal);
        return;
    }

    let raw = parseFloat(input.value);
    if (isNaN(raw) || raw < 0) {
        customDonationAmount = 0;
        if (input.value !== '' && raw < 0) {
            input.value = '0';
        }
        if (warnEl) warnEl.style.display = 'none';
    } else if (raw > subtotal) {
        customDonationAmount = subtotal;
        input.value = subtotal;
        if (warnEl) warnEl.style.display = 'inline';
    } else {
        customDonationAmount = Number(raw.toFixed(2));
        if (warnEl) warnEl.style.display = 'none';
    }

    updateTotalsUI(subtotal);
}

function calculateDonation(subtotal) {
    if (subtotal <= 0) return { d10: 0, selected: 0 };

    let target10 = Math.ceil(subtotal / 10) * 10;
    if (target10 === subtotal) target10 += 10;
    let d10 = Number((target10 - subtotal).toFixed(2));

    let selected = 0;
    if (donationMode === 'round10') {
        selected = d10;
    } else if (donationMode === 'custom') {
        selected = Math.min(Math.max(0, customDonationAmount), subtotal);
        selected = Number(selected.toFixed(2));
    }

    return { d10, selected };
}

function updateTotalsUI(yemekToplam) {
    const don = calculateDonation(yemekToplam);
    const genelToplam = yemekToplam + don.selected;

    const btn10 = document.getElementById('btnRound10');
    if (yemekToplam > 0) {
        btn10.innerText = '+' + don.d10.toFixed(0) + ' ₺ (' + (yemekToplam + don.d10).toFixed(0) + ' ₺)';
    } else {
        btn10.innerText = 'Yuvarla';
    }

    document.getElementById('foodSubtotalText').innerText = formatTL(yemekToplam);
    document.getElementById('donationAmountBadge').innerText = '+' + formatTL(don.selected);
    document.getElementById('donationText').innerText = '+' + formatTL(don.selected);
    document.getElementById('grandTotalText').innerText = formatTL(genelToplam);

    const toplamAdet = sepetKalemleri.reduce((sum, s) => sum + s.adet, 0);
    const mLabel = document.getElementById('mobileCartLabel');
    const mTotal = document.getElementById('mobileCartTotal');
    if (mLabel && mTotal) {
        mLabel.innerText = toplamAdet > 0 ? (toplamAdet + ' ürün sepette') : 'Sepetiniz boş';
        mTotal.innerText = formatTL(genelToplam);
    }
}

function openCardPaymentModal() {
    if (sepetKalemleri.length === 0) return;

    const yemekToplam = getFoodSubtotal();
    const don = calculateDonation(yemekToplam);
    const genelToplam = yemekToplam + don.selected;

    const totalEl = document.getElementById('modalPayGrandTotal');
    const breakdownEl = document.getElementById('modalPayBreakdown');
    if (totalEl) totalEl.innerText = formatTL(genelToplam);
    if (breakdownEl) {
        breakdownEl.innerText = 'Yemek: ' + formatTL(yemekToplam) + ' • Gönüllü Bağış: +' + formatTL(don.selected);
    }

    const drawerEl = document.getElementById('cartOffcanvasDrawer');
    if (drawerEl) {
        const offcanvasInst = bootstrap.Offcanvas.getInstance(drawerEl);
        if (offcanvasInst) {
            offcanvasInst.hide();
        }
    }

    if (cardModalInstance) {
        cardModalInstance.show();
    }
}

function updateLiveCardPreview() {
    const holderVal = (document.getElementById('cardHolderInput')?.value || '').trim();
    const numVal    = (document.getElementById('cardNumberInput')?.value || '').trim();
    const expVal    = (document.getElementById('cardExpiryInput')?.value || '').trim();
    const digits    = numVal.replace(/\D/g, '');

    const prevNum    = document.getElementById('previewCardNumber');
    const prevHolder = document.getElementById('previewCardHolder');
    const prevExp    = document.getElementById('previewCardExpiry');
    const prevBrand  = document.getElementById('previewCardBrandIcon');
    const inputBrand = document.getElementById('inputCardBrandIcon');

    if (prevNum) {
        prevNum.innerText = numVal !== '' ? numVal : '•••• •••• •••• ••••';
    }
    if (prevHolder) {
        prevHolder.innerText = holderVal !== '' ? holderVal.toLocaleUpperCase('tr-TR') : 'KART SAHİBİ';
    }
    if (prevExp) {
        prevExp.innerText = expVal !== '' ? expVal : 'AA/YY';
    }

    let bannerIconHtml = '<i class="fa-solid fa-credit-card text-white-50 fs-5"></i>';
    let inputIconHtml  = '<i class="fa-regular fa-credit-card text-muted fs-5"></i>';

    if (digits.startsWith('4')) {
        bannerIconHtml = '<i class="fa-brands fa-cc-visa text-white fs-4"></i>';
        inputIconHtml  = '<i class="fa-brands fa-cc-visa text-primary fs-4"></i>';
    } else if (digits.startsWith('5') || digits.startsWith('2')) {
        bannerIconHtml = '<i class="fa-brands fa-cc-mastercard text-warning fs-4"></i>';
        inputIconHtml  = '<i class="fa-brands fa-cc-mastercard text-warning fs-4"></i>';
    } else if (digits.startsWith('9')) {
        bannerIconHtml = '<span class="badge bg-info text-dark fw-extrabold" style="font-size:0.65rem;">TROY</span>';
        inputIconHtml  = '<span class="badge bg-info text-dark fw-extrabold" style="font-size:0.62rem;">TROY</span>';
    }

    if (prevBrand) prevBrand.innerHTML = bannerIconHtml;
    if (inputBrand) inputBrand.innerHTML = inputIconHtml;
}

function formatCardNumber(input) {
    let digits = input.value.replace(/\D/g, '').substring(0, 16);
    input.value = digits.replace(/(\d{4})(?=\d)/g, '$1 ');
    updateLiveCardPreview();
}

function formatCardExpiry(input) {
    let digits = input.value.replace(/\D/g, '').substring(0, 4);
    if (digits.length >= 3) {
        input.value = digits.substring(0, 2) + '/' + digits.substring(2);
    } else {
        input.value = digits;
    }
    updateLiveCardPreview();
}

function fillDemoCard() {
    document.getElementById('cardHolderInput').value = 'ALİ EFE ŞAHİN';
    document.getElementById('cardNumberInput').value = '4543 6012 8894 1021';
    document.getElementById('cardExpiryInput').value = '09/29';
    document.getElementById('cardCvvInput').value = '482';
    updateLiveCardPreview();
}

function renderCart() {
    const container = document.getElementById('cartItemsContainer');
    const countBadge = document.getElementById('cartCountBadge');
    const submitBtn = document.getElementById('submitOrderBtn');

    Object.keys(URUNLER).forEach(uidStr => {
        const uid = parseInt(uidStr, 10);
        const badgeEl = document.getElementById('card-badge-' + uid);
        if (badgeEl) {
            const topAdet = getProductTotalInCart(uid);
            badgeEl.style.display = topAdet > 0 ? 'inline-block' : 'none';
            badgeEl.innerText = 'Sepette: ' + topAdet;
        }
    });

    let toplamAdet = 0;
    let yemekToplam = 0;

    if (sepetKalemleri.length === 0) {
        container.innerHTML = `
            <div class="text-center text-muted py-3 small">
                <i class="fa-solid fa-utensils me-1 opacity-50"></i>
                Menüden ürün ekleyerek siparişinizi oluşturun.
            </div>`;
        if (countBadge) countBadge.innerText = '0 Ürün';
        submitBtn.disabled = true;
    } else {
        let html = '';
        sepetKalemleri.forEach((satir, idx) => {
            const u = URUNLER[satir.uid];
            const satirTutar = u.fiyat * satir.adet;
            toplamAdet += satir.adet;
            yemekToplam += satirTutar;

            const notHtml = satir.not
                ? `<div class="fw-semibold" style="color: #c2410c; font-size: 0.71rem;"><i class="fa-solid fa-check me-1"></i>${escapeHtml(satir.not)}</div>`
                : '';

            html += `
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <div class="pe-2 overflow-hidden">
                        <div class="fw-bold text-dark text-truncate" style="font-size: 0.83rem;">${escapeHtml(u.ad)}</div>
                        ${notHtml}
                        <small class="text-muted" style="font-size: 0.73rem;">${formatTL(u.fiyat)} x ${satir.adet}</small>
                    </div>
                    <div class="d-flex align-items-center gap-2 flex-shrink-0">
                        <span class="fw-extrabold text-dark text-nowrap" style="font-size: 0.83rem;">${formatTL(satirTutar)}</span>
                        <div class="qty-control">
                            <button type="button" class="qty-btn" style="width:24px;height:24px;font-size:0.8rem;" onclick="changeCartLineQty(${idx}, -1)">−</button>
                            <span class="fw-bold" style="font-size: 0.78rem;">${satir.adet}</span>
                            <button type="button" class="qty-btn plus" style="width:24px;height:24px;font-size:0.8rem;" onclick="changeCartLineQty(${idx}, 1)">+</button>
                        </div>
                    </div>
                </div>`;
        });
        container.innerHTML = html;
        if (countBadge) countBadge.innerText = toplamAdet + ' Ürün';
        submitBtn.disabled = false;
    }

    yemekToplam = Number(yemekToplam.toFixed(2));

    // Özel destek input sınırını sipariş tutarıyla eşitle
    const customInput = document.getElementById('customDonationInput');
    const maxHint = document.getElementById('customDonationMaxHint');
    const warnEl = document.getElementById('customDonationWarn');
    if (customInput && maxHint) {
        customInput.max = yemekToplam;
        maxHint.innerText = 'Maksimum destek: ' + formatTL(yemekToplam);
        if (yemekToplam <= 0) {
            customDonationAmount = 0;
            customInput.value = '';
            customInput.disabled = true;
            if (warnEl) warnEl.style.display = 'none';
        } else {
            customInput.disabled = false;
            if (customDonationAmount > yemekToplam) {
                customDonationAmount = yemekToplam;
                customInput.value = yemekToplam;
            }
        }
    }

    updateTotalsUI(yemekToplam);
    renderUpsellSuggestions();
}

function prepareCheckoutSubmit() {
    if (sepetKalemleri.length === 0) return false;

    if (IS_CUSTOMER_MODE) {
        const holder = (document.getElementById('cardHolderInput')?.value || '').trim();
        const num    = (document.getElementById('cardNumberInput')?.value || '').replace(/\s+/g, '');
        const exp    = (document.getElementById('cardExpiryInput')?.value || '').trim();
        const cvv    = (document.getElementById('cardCvvInput')?.value || '').trim();

        if (holder.length < 3 || num.length < 16 || exp.length < 5 || cvv.length < 3) {
            alert('Lütfen kart bilgilerini eksiksiz girin veya "Hızlı Doldur" butonuna basın.');
            return false;
        }
    }

    let yemekToplam = 0;
    const payload = sepetKalemleri.map(satir => {
        yemekToplam += URUNLER[satir.uid].fiyat * satir.adet;
        return {
            id: satir.uid,
            adet: satir.adet,
            not: satir.not
        };
    });

    yemekToplam = Number(yemekToplam.toFixed(2));
    const don = calculateDonation(yemekToplam);

    if (don.selected > yemekToplam) {
        alert('Destek tutarı sipariş tutarından fazla olamaz.');
        return false;
    }

    document.getElementById('sepetJsonInput').value = JSON.stringify(payload);
    document.getElementById('bagisTutariInput').value = don.selected.toFixed(2);
    document.getElementById('siparisNotuHidden').value = document.getElementById('orderNoteInput').value.trim();

    return true;
}
</script>
</body>
</html>