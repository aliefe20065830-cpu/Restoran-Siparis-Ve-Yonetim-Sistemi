<?php
require_once 'db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$siparis_id = intval($_GET['id'] ?? 0);
$kaynak     = $_GET['kaynak'] ?? 'musteri';

if ($siparis_id <= 0) {
    header("Location: siparis.php");
    exit;
}

$stmt = $db->prepare("SELECT s.*, m.masa_no 
                      FROM siparisler s 
                      LEFT JOIN masalar m ON s.masa_id = m.id 
                      WHERE s.id = ? LIMIT 1");
$stmt->execute([$siparis_id]);
$siparis = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$siparis) {
    header("Location: siparis.php");
    exit;
}

$d_stmt = $db->prepare("SELECT sd.*, u.urun_adi, u.fiyat AS urun_fiyat 
                        FROM siparis_detay sd 
                        LEFT JOIN urunler u ON sd.urun_id = u.id 
                        WHERE sd.siparis_id = ? 
                        ORDER BY sd.id ASC");
$d_stmt->execute([$siparis_id]);
$kalemler = $d_stmt->fetchAll(PDO::FETCH_ASSOC);

// Değerlendirme tablosunu hazırla ve tek dokunuş yıldız oylamasını işle
$mevcut_puanlar = [];
try {
    $db->exec("CREATE TABLE IF NOT EXISTS urun_degerlendirmeleri (
        id INT AUTO_INCREMENT PRIMARY KEY,
        siparis_id INT NOT NULL,
        urun_id INT NOT NULL,
        puan TINYINT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_siparis_urun (siparis_id, urun_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_puanla'])) {
        header('Content-Type: application/json; charset=utf-8');
        $oy_urun_id = intval($_POST['urun_id'] ?? 0);
        $oy_puan    = intval($_POST['puan'] ?? 0);

        $siparisteki_urunler = array_map(fn($item) => intval($item['urun_id']), $kalemler);

        if (($siparis['durum'] ?? '') !== 'tamamlandi') {
            echo json_encode(['ok' => false, 'msg' => 'Sipariş servis edildikten sonra değerlendirme yapabilirsiniz.']);
            exit;
        }
        if ($oy_urun_id <= 0 || !in_array($oy_urun_id, $siparisteki_urunler, true) || $oy_puan < 1 || $oy_puan > 5) {
            echo json_encode(['ok' => false, 'msg' => 'Geçersiz ürün veya puan.']);
            exit;
        }

        $oy_stmt = $db->prepare("INSERT INTO urun_degerlendirmeleri (siparis_id, urun_id, puan) 
                                 VALUES (?, ?, ?) 
                                 ON DUPLICATE KEY UPDATE puan = VALUES(puan)");
        $oy_stmt->execute([$siparis_id, $oy_urun_id, $oy_puan]);

        echo json_encode(['ok' => true, 'urun_id' => $oy_urun_id, 'puan' => $oy_puan]);
        exit;
    }

    $p_stmt = $db->prepare("SELECT urun_id, puan FROM urun_degerlendirmeleri WHERE siparis_id = ?");
    $p_stmt->execute([$siparis_id]);
    foreach ($p_stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $mevcut_puanlar[intval($row['urun_id'])] = intval($row['puan']);
    }
} catch (Exception $e) {
    $mevcut_puanlar = [];
}

$benzersiz_urunler = [];
foreach ($kalemler as $k) {
    $uid = intval($k['urun_id'] ?? 0);
    if ($uid > 0 && !isset($benzersiz_urunler[$uid])) {
        $benzersiz_urunler[$uid] = $k['urun_adi'] ?? 'Ürün';
    }
}

$yemek_tutari  = floatval($siparis['toplam_tutar'] ?? 0);
$bagis_tutari  = floatval($siparis['bagis_tutari'] ?? 0);
$genel_toplam  = $yemek_tutari + $bagis_tutari;
$masa_adi      = $siparis['masa_no'] ?? ('Masa #' . intval($siparis['masa_id']));
$fis_kodu      = 'RP-' . date('Y') . '-' . str_pad($siparis_id, 5, '0', STR_PAD_LEFT);

$ham_tarih = $siparis['tarih'] ?? $siparis['created_at'] ?? $siparis['olusturma_tarihi'] ?? null;
$tarih_str = $ham_tarih ? date('d.m.Y H:i', strtotime($ham_tarih)) : date('d.m.Y H:i');

$durum_metni = [
    'bekliyor'     => 'MUTFAK SIRASINDA',
    'hazirlaniyor' => 'HAZIRLANIYOR',
    'tamamlandi'   => 'SERVİS EDİLDİ'
][$siparis['durum']] ?? 'ONAYLANDI';

$odeme_damgasi = ($kaynak === 'masalar')
    ? '✓ KASADAN NAKİT ÖDENDİ'
    : '✓ KARTLA PEŞİN ÖDENDİ';

$geri_url  = 'siparis.php?masa_id=' . intval($siparis['masa_id']) . '&mod=musteri';
$geri_yazi = 'Menüye Dön';
if ($kaynak === 'masalar') {
    $geri_url  = 'masalar.php';
    $geri_yazi = 'Masalara Dön';
} elseif ($kaynak === 'admin') {
    $geri_url  = 'admin.php';
    $geri_yazi = 'Yönetim Paneline Dön';
}

$barkod_deseni = [];
$seed_str = md5($fis_kodu);
for ($i = 0; $i < 42; $i++) {
    $val = hexdec($seed_str[$i % 32]);
    $barkod_deseni[] = ($val % 3) + 1;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dijital Adisyon #<?php echo $siparis_id; ?> | RestoPlus</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-dark: #11151f;
            --bg-dark-2: #1c2232;
            --paper-bg: #fffdf9;
            --ink-dark: #18181b;
            --ink-muted: #52525b;
            --accent: #f97316;
            --green: #059669;
        }

        body {
            background: radial-gradient(circle at 50% 0%, rgba(249, 115, 22, 0.18) 0%, transparent 50%),
                        linear-gradient(160deg, var(--bg-dark) 0%, var(--bg-dark-2) 100%);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 28px 16px 40px 16px;
            font-family: 'Plus Jakarta Sans', sans-serif;
            color: var(--ink-dark);
            font-variant-numeric: tabular-nums;
        }

        .printer-slot {
            width: 100%;
            max-width: 400px;
            height: 14px;
            background: #090b10;
            border-radius: 10px;
            border: 1px solid rgba(255, 255, 255, 0.12);
            box-shadow: inset 0 4px 10px rgba(0, 0, 0, 0.85), 0 2px 10px rgba(0, 0, 0, 0.4);
            position: relative;
            z-index: 3;
        }

        .thermal-wrapper {
            width: 100%;
            max-width: 376px;
            margin-top: -6px;
            filter: drop-shadow(0 22px 35px rgba(0, 0, 0, 0.45));
            animation: printOut 0.65s cubic-bezier(0.22, 1, 0.36, 1) forwards;
            transform-origin: top center;
        }

        @keyframes printOut {
            0% {
                opacity: 0;
                transform: translateY(-28px) scaleY(0.92);
            }
            100% {
                opacity: 1;
                transform: translateY(0) scaleY(1);
            }
        }

        .serrated-top {
            height: 12px;
            width: 100%;
            background:
                linear-gradient(135deg, transparent 50%, var(--paper-bg) 50%) 0 0 / 16px 12px repeat-x,
                linear-gradient(225deg, transparent 50%, var(--paper-bg) 50%) 0 0 / 16px 12px repeat-x;
        }

        .serrated-bottom {
            height: 12px;
            width: 100%;
            background:
                linear-gradient(45deg, transparent 50%, var(--paper-bg) 50%) 0 0 / 16px 12px repeat-x,
                linear-gradient(-45deg, transparent 50%, var(--paper-bg) 50%) 0 0 / 16px 12px repeat-x;
        }

        .thermal-paper {
            background-color: var(--paper-bg);
            background-image: repeating-linear-gradient(
                0deg,
                rgba(0, 0, 0, 0.012) 0px,
                rgba(0, 0, 0, 0.012) 1px,
                transparent 1px,
                transparent 3px
            );
            padding: 18px 24px 20px 24px;
            font-family: 'JetBrains Mono', monospace;
            color: var(--ink-dark);
            position: relative;
        }

        .receipt-brand {
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-weight: 800;
            font-size: 1.45rem;
            letter-spacing: -0.04em;
            color: #11151f;
            line-height: 1.1;
        }

        .receipt-brand span {
            color: var(--accent);
        }

        .dashed-line {
            border-top: 1.5px dashed #a1a1aa;
            margin: 13px 0;
        }

        .double-line {
            border-top: 2px solid #18181b;
            border-bottom: 1px solid #18181b;
            height: 5px;
            margin: 13px 0;
        }

        .meta-row {
            display: flex;
            justify-content: space-between;
            font-size: 0.76rem;
            line-height: 1.65;
            color: var(--ink-muted);
        }

        .meta-row strong {
            color: var(--ink-dark);
            font-weight: 700;
        }

        .receipt-item {
            margin-bottom: 9px;
            font-size: 0.81rem;
        }

        .receipt-item-main {
            display: flex;
            align-items: baseline;
            gap: 6px;
        }

        .item-name {
            font-weight: 700;
            color: var(--ink-dark);
        }

        .item-dots {
            flex: 1;
            border-bottom: 1.5px dotted #a1a1aa;
            margin: 0 2px;
            position: relative;
            top: -3px;
        }

        .item-price {
            font-weight: 700;
            white-space: nowrap;
        }

        .item-note {
            font-size: 0.71rem;
            color: #71717a;
            padding-left: 18px;
            margin-top: 2px;
        }

        .donation-box {
            border: 1.5px dashed #10b981;
            background: rgba(16, 185, 129, 0.06);
            border-radius: 10px;
            padding: 10px 12px;
            margin: 12px 0;
        }

        .paid-stamp {
            display: inline-block;
            border: 2px solid #059669;
            color: #059669;
            font-weight: 800;
            font-size: 0.72rem;
            letter-spacing: 0.06em;
            padding: 3px 12px;
            border-radius: 6px;
            transform: rotate(-2deg);
        }

        .barcode-bars {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 2px;
            height: 38px;
            margin: 12px auto 5px auto;
        }

        .barcode-bar {
            background: #18181b;
            height: 100%;
            display: inline-block;
        }

        .receipt-actions {
            width: 100%;
            max-width: 376px;
            margin-top: 22px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        .btn-action-print {
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            color: #ffffff;
            border-radius: 14px;
            padding: 12px 14px;
            font-size: 0.85rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
            transition: all 0.2s;
        }

        .btn-action-print:hover {
            background: rgba(255, 255, 255, 0.18);
            color: #ffffff;
        }

        .btn-action-back {
            background: linear-gradient(135deg, #f97316, #ea580c);
            border: none;
            color: #ffffff;
            border-radius: 14px;
            padding: 12px 14px;
            font-size: 0.85rem;
            font-weight: 800;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
            box-shadow: 0 8px 20px rgba(249, 115, 22, 0.35);
            transition: all 0.2s;
        }

        .btn-action-back:hover {
            background: linear-gradient(135deg, #ea580c, #c2410c);
            color: #ffffff;
            transform: translateY(-1px);
        }

        /* Tek Dokunuş Ürün Değerlendirme Kartı (Servis Edildiğinde Aktif) */
        .rating-card {
            width: 100%;
            max-width: 376px;
            margin-top: 16px;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.14);
            backdrop-filter: blur(8px);
            border-radius: 18px;
            padding: 14px 16px;
            color: #ffffff;
        }
        .rating-item-row {
            background: rgba(17, 21, 31, 0.55);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 12px;
            padding: 8px 11px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .star-btn {
            background: transparent;
            border: none;
            padding: 2px 3px;
            font-size: 1.05rem;
            color: #64748b;
            cursor: pointer;
            transition: transform 0.12s, color 0.15s;
            line-height: 1;
        }
        .star-btn:hover {
            transform: scale(1.18);
        }
        .star-btn.active {
            color: #fbbf24;
        }

        @media print {
            body {
                background: #ffffff !important;
                padding: 0 !important;
                display: block !important;
            }
            .printer-slot, .receipt-actions, .rating-card {
                display: none !important;
            }
            .thermal-wrapper {
                max-width: 80mm !important;
                margin: 0 auto !important;
                filter: none !important;
                animation: none !important;
            }
            .thermal-paper {
                background: #ffffff !important;
            }
        }
    </style>
</head>
<body>

    <div class="printer-slot"></div>

    <div class="thermal-wrapper">
        <div class="serrated-top"></div>

        <div class="thermal-paper">
            <div class="text-center mb-2">
                <div class="receipt-brand">Resto<span>Plus</span></div>
                <div style="font-size: 0.7rem; color: #52525b; font-weight: 600; margin-top: 2px;">
                    DİJİTAL ADİSYON & GÖNÜLLÜ DESTEK FİŞİ
                </div>
                <div class="mt-2">
                    <span class="paid-stamp"><?php echo $odeme_damgasi; ?></span>
                </div>
            </div>

            <div class="dashed-line"></div>

            <div class="meta-row">
                <span>FİŞ NO:</span>
                <strong>#<?php echo $siparis_id; ?></strong>
            </div>
            <div class="meta-row">
                <span>MASA:</span>
                <strong><?php echo htmlspecialchars($masa_adi); ?></strong>
            </div>
            <div class="meta-row">
                <span>TARİH / SAAT:</span>
                <strong><?php echo $tarih_str; ?></strong>
            </div>
            <div class="meta-row">
                <span>SİPARİŞ DURUMU:</span>
                <strong><?php echo $durum_metni; ?></strong>
            </div>

            <div class="dashed-line"></div>

            <div style="font-size: 0.69rem; font-weight: 800; color: #71717a; letter-spacing: 0.05em; margin-bottom: 8px;">
                SİPARİŞ DETAYI
            </div>

            <?php if (!empty($kalemler)): ?>
                <?php foreach ($kalemler as $k): 
                    $adet = intval($k['adet']);
                    $birim = 0;
                    if (isset($k['birim_fiyat']) && floatval($k['birim_fiyat']) > 0) {
                        $birim = floatval($k['birim_fiyat']);
                    } elseif (isset($k['fiyat']) && floatval($k['fiyat']) > 0) {
                        $birim = floatval($k['fiyat']);
                    } else {
                        $birim = floatval($k['urun_fiyat'] ?? 0);
                    }
                    $satir_tutar = $birim * $adet;
                ?>
                    <div class="receipt-item">
                        <div class="receipt-item-main">
                            <span class="item-name"><?php echo $adet; ?>x <?php echo htmlspecialchars($k['urun_adi'] ?? 'Ürün'); ?></span>
                            <span class="item-dots"></span>
                            <span class="item-price"><?php echo number_format($satir_tutar, 2, ',', '.'); ?> ₺</span>
                        </div>
                        <?php if (!empty($k['notlar'])): ?>
                            <div class="item-note">* <?php echo htmlspecialchars($k['notlar']); ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="receipt-item">
                    <div class="receipt-item-main">
                        <span class="item-name">Restoran Siparişi</span>
                        <span class="item-dots"></span>
                        <span class="item-price"><?php echo number_format($yemek_tutari, 2, ',', '.'); ?> ₺</span>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($siparis['siparis_notu'])): ?>
                <div style="font-size: 0.72rem; background: #f4f4f5; padding: 6px 9px; border-radius: 6px; margin-top: 8px; color: #3f3f46;">
                    <strong>Masa Notu:</strong> <?php echo htmlspecialchars($siparis['siparis_notu']); ?>
                </div>
            <?php endif; ?>

            <div class="dashed-line"></div>

            <div class="meta-row" style="font-size: 0.8rem;">
                <span>Yemek Ara Toplamı:</span>
                <strong><?php echo number_format($yemek_tutari, 2, ',', '.'); ?> ₺</strong>
            </div>

            <?php if ($bagis_tutari > 0): ?>
                <div class="donation-box">
                    <div class="d-flex justify-content-between align-items-center" style="font-size: 0.8rem; color: #065f46; font-weight: 800;">
                        <span><i class="fa-solid fa-heart text-danger me-1"></i> Gönüllü Bağış:</span>
                        <span>+<?php echo number_format($bagis_tutari, 2, ',', '.'); ?> ₺</span>
                    </div>
                    <div style="font-size: 0.68rem; color: #047857; margin-top: 3px; line-height: 1.35;">
                        Para üstü yuvarlama katkınız topluluk bağış havuzuna aktarıldı. Teşekkür ederiz!
                    </div>
                </div>
            <?php else: ?>
                <div class="meta-row" style="font-size: 0.76rem;">
                    <span>Gönüllü Bağış:</span>
                    <span>0,00 ₺</span>
                </div>
            <?php endif; ?>

            <div class="double-line"></div>

            <div class="d-flex justify-content-between align-items-baseline" style="font-size: 1.08rem; font-weight: 800;">
                <span>TOPLAM ÖDENEN</span>
                <span><?php echo number_format($genel_toplam, 2, ',', '.'); ?> ₺</span>
            </div>

            <div class="dashed-line"></div>

            <div class="text-center">
                <div class="barcode-bars" aria-hidden="true">
                    <?php foreach ($barkod_deseni as $w): ?>
                        <span class="barcode-bar" style="width: <?php echo $w; ?>px;"></span>
                    <?php endforeach; ?>
                </div>
                <div style="font-size: 0.72rem; font-weight: 700; letter-spacing: 0.14em; color: #3f3f46;">
                    <?php echo $fis_kodu; ?>
                </div>
                <div style="font-size: 0.68rem; color: #71717a; margin-top: 6px;">
                    Afiyet olsun! Siparişiniz mutfağa iletildi.
                </div>
            </div>
        </div>

        <div class="serrated-bottom"></div>
    </div>

    <?php if (($siparis['durum'] ?? '') === 'tamamlandi' && !empty($benzersiz_urunler)): ?>
    <div class="rating-card">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="fw-extrabold" style="font-size: 0.82rem;">
                <i class="fa-solid fa-star text-warning me-1"></i>Lezzetleri Değerlendir
            </span>
            <span class="badge rounded-pill" style="background: rgba(251,191,36,0.18); color: #fcd34d; font-size: 0.66rem;">
                Tek Dokunuş
            </span>
        </div>
        <div class="d-grid gap-2">
            <?php foreach ($benzersiz_urunler as $b_uid => $b_ad): 
                $secili_oy = $mevcut_puanlar[$b_uid] ?? 0;
            ?>
                <div class="rating-item-row" data-urun-id="<?php echo $b_uid; ?>">
                    <div class="overflow-hidden">
                        <div class="fw-bold text-truncate" style="font-size: 0.78rem;"><?php echo htmlspecialchars($b_ad); ?></div>
                        <small class="rating-status-text" style="font-size: 0.67rem; color: <?php echo $secili_oy > 0 ? '#6ee7b7' : '#94a3b8'; ?>;">
                            <?php echo $secili_oy > 0 ? ($secili_oy . '/5 Puan verildi ✓') : 'Yıldıza dokunarak oyla'; ?>
                        </small>
                    </div>
                    <div class="d-flex align-items-center flex-shrink-0 star-group">
                        <?php for ($s = 1; $s <= 5; $s++): ?>
                            <button type="button" 
                                    class="star-btn <?php echo ($s <= $secili_oy) ? 'active' : ''; ?>" 
                                    data-star="<?php echo $s; ?>"
                                    onclick="rateReceiptItem(<?php echo $b_uid; ?>, <?php echo $s; ?>, this)"
                                    aria-label="<?php echo $s; ?> Yıldız">
                                <i class="fa-solid fa-star"></i>
                            </button>
                        <?php endfor; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="receipt-actions">
        <button type="button" onclick="window.print()" class="btn-action-print">
            <i class="fa-solid fa-print"></i>
            <span>Yazdır / PDF</span>
        </button>
        <a href="<?php echo htmlspecialchars($geri_url); ?>" class="btn-action-back">
            <i class="fa-solid fa-arrow-left"></i>
            <span><?php echo htmlspecialchars($geri_yazi); ?></span>
        </a>
    </div>

    <script>
    function rateReceiptItem(urunId, puan, btnEl) {
        const row = btnEl.closest('.rating-item-row');
        if (!row) return;

        row.querySelectorAll('.star-btn').forEach(b => {
            const val = parseInt(b.getAttribute('data-star'), 10);
            b.classList.toggle('active', val <= puan);
        });

        const statusEl = row.querySelector('.rating-status-text');
        if (statusEl) {
            statusEl.style.color = '#fcd34d';
            statusEl.innerText = 'Kaydediliyor...';
        }

        const formData = new FormData();
        formData.append('ajax_puanla', '1');
        formData.append('urun_id', urunId);
        formData.append('puan', puan);

        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (statusEl) {
                if (data.ok) {
                    statusEl.style.color = '#6ee7b7';
                    statusEl.innerText = puan + '/5 Puan verildi ✓';
                } else {
                    statusEl.style.color = '#fca5a5';
                    statusEl.innerText = data.msg || 'Hata oluştu';
                }
            }
        })
        .catch(() => {
            if (statusEl) {
                statusEl.style.color = '#fca5a5';
                statusEl.innerText = 'Bağlantı hatası';
            }
        });
    }
    </script>

</body>
</html>
