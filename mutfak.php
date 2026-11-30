<?php
require_once 'db.php';
require_once 'auth.php';

$aktif_personel = yetkiKontrol(['admin', 'garson']);
$mesaj = '';

// Mutfak ekranı gizleme sütunu (masa boşaltıldığında eski siparişlerin mutfaktan düşmesi için)
try {
    $db->exec("ALTER TABLE siparisler ADD COLUMN mutfak_gizle TINYINT(1) NOT NULL DEFAULT 0");
} catch (Exception $e) {
    // Sütun zaten mevcutsa devam et
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['durum_guncelle'])) {
    $siparis_id = intval($_POST['siparis_id'] ?? 0);
    $yeni_durum = $_POST['yeni_durum'] ?? '';

    if ($siparis_id > 0 && in_array($yeni_durum, ['bekliyor', 'hazirlaniyor', 'tamamlandi'], true)) {
        $onceki = $db->prepare("SELECT s.durum, s.mutfak_gizle, m.durum AS masa_durum 
                                FROM siparisler s 
                                INNER JOIN masalar m ON s.masa_id = m.id 
                                WHERE s.id = ?");
        $onceki->execute([$siparis_id]);
        $kayit = $onceki->fetch(PDO::FETCH_ASSOC);
        $mevcut_durum = $kayit['durum'] ?? false;
        $masa_durum   = $kayit['masa_durum'] ?? '';
        $gizli_mi     = intval($kayit['mutfak_gizle'] ?? 1);

        $izin_verilen = [
            'bekliyor' => 'hazirlaniyor',
            'hazirlaniyor' => 'tamamlandi',
            'tamamlandi' => 'hazirlaniyor'
        ];

        if ($mevcut_durum !== false && $masa_durum === 'dolu' && $gizli_mi === 0 && isset($izin_verilen[$mevcut_durum]) && $izin_verilen[$mevcut_durum] === $yeni_durum) {
            $db->prepare("UPDATE siparisler SET durum = ? WHERE id = ?")->execute([$yeni_durum, $siparis_id]);
            $mesaj = "#" . $siparis_id . " numaralı sipariş durumu güncellendi.";
        }
    }
}

$aktif_siparisler = $db->query("SELECT s.*, m.masa_no 
                                FROM siparisler s 
                                INNER JOIN masalar m ON s.masa_id = m.id 
                                WHERE s.durum IN ('bekliyor', 'hazirlaniyor') 
                                  AND s.mutfak_gizle = 0 
                                  AND m.durum = 'dolu'
                                ORDER BY FIELD(s.durum, 'bekliyor', 'hazirlaniyor'), s.id ASC")->fetchAll(PDO::FETCH_ASSOC);

$tamamlanan_siparisler = $db->query("SELECT s.*, m.masa_no 
                                     FROM siparisler s 
                                     INNER JOIN masalar m ON s.masa_id = m.id 
                                     WHERE s.durum = 'tamamlandi' 
                                       AND s.mutfak_gizle = 0 
                                       AND m.durum = 'dolu'
                                     ORDER BY s.id DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);

$detay_haritasi = [];
$tum_idler = array_merge(
    array_column($aktif_siparisler, 'id'),
    array_column($tamamlanan_siparisler, 'id')
);

if (!empty($tum_idler)) {
    $placeholders = implode(',', array_fill(0, count($tum_idler), '?'));
    $d_stmt = $db->prepare("SELECT sd.*, u.urun_adi 
                            FROM siparis_detay sd 
                            LEFT JOIN urunler u ON sd.urun_id = u.id 
                            WHERE sd.siparis_id IN ($placeholders) 
                            ORDER BY sd.id ASC");
    $d_stmt->execute($tum_idler);
    foreach ($d_stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $detay_haritasi[$row['siparis_id']][] = $row;
    }
}

$bekleyen_sayisi   = count(array_filter($aktif_siparisler, fn($s) => $s['durum'] === 'bekliyor'));
$hazirlanan_sayisi = count(array_filter($aktif_siparisler, fn($s) => $s['durum'] === 'hazirlaniyor'));
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RestoPlus | Mutfak Sipariş Ekranı</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .kds-card {
            background: #ffffff;
            border-radius: 22px;
            border: 1px solid rgba(229, 231, 235, 0.95);
            box-shadow: 0 8px 24px rgba(17, 24, 39, 0.05);
            overflow: hidden;
            height: 100%;
            display: flex;
            flex-direction: column;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .kds-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 30px rgba(17, 24, 39, 0.08);
        }
        .kds-header-bekliyor {
            background: radial-gradient(circle at 90% 10%, rgba(249, 115, 22, 0.35) 0%, transparent 55%),
                        linear-gradient(135deg, #11151f, #1c2232);
            color: #ffffff;
            padding: 16px 20px;
            border-bottom: 3px solid #f97316;
        }
        .kds-header-hazirlaniyor {
            background: radial-gradient(circle at 90% 10%, rgba(14, 165, 233, 0.35) 0%, transparent 55%),
                        linear-gradient(135deg, #0f172a, #1e293b);
            color: #ffffff;
            padding: 16px 20px;
            border-bottom: 3px solid #0ea5e9;
        }
        .kds-item-row {
            padding: 12px 0;
            border-bottom: 1px dashed #e5e7eb;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .kds-item-row:last-child { border-bottom: none; }
        .qty-pill {
            background: #11151f;
            color: #ffffff;
            font-weight: 800;
            font-size: 0.82rem;
            padding: 4px 10px;
            border-radius: 9px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 34px;
            flex-shrink: 0;
        }
        .item-note-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #fffbeb;
            color: #b45309;
            border: 1px solid #fde68a;
            font-size: 0.74rem;
            font-weight: 700;
            padding: 3px 9px;
            border-radius: 8px;
            margin-top: 5px;
        }
        .btn-hazirla {
            background: linear-gradient(135deg, #0284c7, #0ea5e9);
            color: #ffffff;
            border: none;
            border-radius: 14px;
            padding: 11px 16px;
            font-weight: 800;
            font-size: 0.88rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow: 0 6px 16px rgba(14, 165, 233, 0.25);
            transition: all 0.2s;
        }
        .btn-hazirla:hover {
            background: linear-gradient(135deg, #0369a1, #0284c7);
            color: #ffffff;
            transform: translateY(-1px);
        }
        .btn-teslim {
            background: linear-gradient(135deg, #059669, #10b981);
            color: #ffffff;
            border: none;
            border-radius: 14px;
            padding: 11px 16px;
            font-weight: 800;
            font-size: 0.88rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow: 0 6px 16px rgba(16, 185, 129, 0.25);
            transition: all 0.2s;
        }
        .btn-teslim:hover {
            background: linear-gradient(135deg, #047857, #059669);
            color: #ffffff;
            transform: translateY(-1px);
        }
    </style>
</head>
<body>

<?php personelNavbarGetir('mutfak.php', 'Mutfak Ekranı', 'CANLI MUTFAK SİPARİŞ AKIŞI (KDS)'); ?>

<div class="container pb-5" style="max-width: 1280px; padding: 0 20px;">

    <?php if ($mesaj !== ''): ?>
        <div class="alert alert-success border-0 rounded-4 shadow-sm fw-bold small mb-4">
            <i class="fa-solid fa-circle-check me-2"></i><?php echo htmlspecialchars($mesaj); ?>
        </div>
    <?php endif; ?>

    <div class="rp-surface-card p-3 px-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div class="d-flex flex-wrap align-items-center gap-3">
            <div>
                <h5 class="fw-extrabold text-dark mb-1" style="font-size: 1.12rem;">
                    <i class="fa-solid fa-fire-burner text-warning me-2"></i>Mutfak Sipariş Kuyruğu
                </h5>
                <p class="text-muted small mb-0">Ödemesi tamamlanan siparişler anında mutfağa düşer</p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge rounded-pill px-3 py-2 fw-bold" style="background:#fff7ed; color:#ea580c; border:1px solid #fed7aa; font-size:0.78rem;">
                    🔔 Yeni Bekleyen: <?php echo $bekleyen_sayisi; ?>
                </span>
                <span class="badge rounded-pill px-3 py-2 fw-bold" style="background:#e0f2fe; color:#0284c7; border:1px solid #bae6fd; font-size:0.78rem;">
                    👨‍🍳 Hazırlanan: <?php echo $hazirlanan_sayisi; ?>
                </span>
            </div>
        </div>

        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-light text-muted border rounded-pill px-3 py-2 d-inline-flex align-items-center gap-2" style="font-size:0.76rem;">
                <span class="live-dot-sm"></span> Canlı Akış (<span id="countdownText">15</span> sn)
            </span>
            <button type="button" class="btn btn-sm btn-dark rounded-pill px-3 py-2 fw-bold d-inline-flex align-items-center gap-2" onclick="location.reload()">
                <i class="fa-solid fa-arrows-rotate text-warning"></i>
                <span>Yenile</span>
            </button>
        </div>
    </div>

    <?php if (!empty($aktif_siparisler)): ?>
        <div class="row g-4 mb-5">
            <?php foreach ($aktif_siparisler as $s): 
                $is_bekliyor = $s['durum'] === 'bekliyor';
                $kalemler = $detay_haritasi[$s['id']] ?? [];
            ?>
                <div class="col-md-6 col-lg-4">
                    <div class="kds-card">
                        <div class="<?php echo $is_bekliyor ? 'kds-header-bekliyor' : 'kds-header-hazirlaniyor'; ?> d-flex justify-content-between align-items-center gap-2">
                            <div style="line-height: 1.25;">
                                <div class="fw-extrabold" style="font-size: 1.15rem;">
                                    <?php echo htmlspecialchars($s['masa_no'] ?? ('Masa #' . $s['masa_id'])); ?>
                                </div>
                                <small class="text-white-50 fw-semibold" style="font-size: 0.76rem;">
                                    Sipariş #<?php echo $s['id']; ?> • <?php echo number_format($s['toplam_tutar'], 2); ?> TL (Ödendi)
                                </small>
                            </div>
                            <span class="badge rounded-pill px-3 py-2 fw-extrabold" style="<?php echo $is_bekliyor ? 'background:#f97316; color:#fff;' : 'background:#0ea5e9; color:#fff;'; ?> font-size:0.68rem; letter-spacing:0.02em;">
                                <?php echo $is_bekliyor ? '🔔 YENİ SİPARİŞ' : '👨‍🍳 HAZIRLANIYOR'; ?>
                            </span>
                        </div>

                        <div class="p-3 px-4 flex-grow-1">
                            <?php if (!empty($s['siparis_notu'])): ?>
                                <div class="alert alert-warning border-0 rounded-3 py-2 px-3 small fw-bold mb-2 d-flex align-items-center gap-2">
                                    <i class="fa-solid fa-comment-dots"></i>
                                    <span>Masa Notu: <?php echo htmlspecialchars($s['siparis_notu']); ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($kalemler)): ?>
                                <?php foreach ($kalemler as $k): ?>
                                    <div class="kds-item-row">
                                        <span class="qty-pill"><?php echo intval($k['adet']); ?>x</span>
                                        <div>
                                            <div class="fw-bold text-dark" style="font-size: 0.94rem;"><?php echo htmlspecialchars($k['urun_adi'] ?? 'Ürün'); ?></div>
                                            <?php if (!empty($k['notlar'])): ?>
                                                <div class="item-note-pill">
                                                    <i class="fa-solid fa-pen-nib"></i>
                                                    <span><?php echo htmlspecialchars($k['notlar']); ?></span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-center py-4 text-muted small">
                                    <i class="fa-solid fa-receipt opacity-50 me-1"></i> Adisyon kalemi bulunmuyor (<?php echo number_format($s['toplam_tutar'], 2); ?> TL)
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="p-3 px-4 bg-light border-top">
                            <form method="POST">
                                <input type="hidden" name="siparis_id" value="<?php echo $s['id']; ?>">
                                <?php if ($is_bekliyor): ?>
                                    <input type="hidden" name="yeni_durum" value="hazirlaniyor">
                                    <button type="submit" name="durum_guncelle" class="btn-hazirla w-100">
                                        <i class="fa-solid fa-fire"></i>
                                        <span>Hazırlamaya Başla</span>
                                    </button>
                                <?php else: ?>
                                    <input type="hidden" name="yeni_durum" value="tamamlandi">
                                    <button type="submit" name="durum_guncelle" class="btn-teslim w-100">
                                        <i class="fa-solid fa-check-double"></i>
                                        <span>Hazır / Servise Çıkar</span>
                                    </button>
                                <?php endif; ?>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="rp-surface-card p-5 text-center mb-5">
            <div style="width:64px; height:64px; border-radius:20px; background:#fff7ed; color:#f97316; display:inline-flex; align-items:center; justify-content:center; font-size:1.7rem; margin-bottom:12px;">
                <i class="fa-solid fa-mug-hot"></i>
            </div>
            <h5 class="fw-extrabold text-dark mb-1">Şu an bekleyen sipariş yok</h5>
            <p class="text-muted small mb-0">Müşteriler ödeme yaptığında siparişler otomatik olarak buraya düşer.</p>
        </div>
    <?php endif; ?>

    <?php if (!empty($tamamlanan_siparisler)): ?>
        <div class="rp-surface-card p-4">
            <h6 class="fw-extrabold text-dark mb-3 pb-2 border-bottom">
                <i class="fa-solid fa-circle-check text-success me-2"></i>Son Tamamlanan & Servise Çıkan Siparişler
            </h6>
            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead>
                        <tr class="text-muted border-bottom">
                            <th>Sipariş #</th>
                            <th>Masa</th>
                            <th>İçerik</th>
                            <th>Tutar</th>
                            <th class="text-end">İşlem</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tamamlanan_siparisler as $ts): 
                            $kalemler = $detay_haritasi[$ts['id']] ?? [];
                            $ozet = !empty($kalemler) ? implode(', ', array_map(fn($x) => $x['adet'] . 'x ' . ($x['urun_adi'] ?? ''), $kalemler)) : 'Kayıtlı adisyon';
                        ?>
                            <tr>
                                <td class="fw-bold">#<?php echo $ts['id']; ?></td>
                                <td><span class="badge bg-dark rounded-pill px-3"><?php echo htmlspecialchars($ts['masa_no'] ?? ('Masa #' . $ts['masa_id'])); ?></span></td>
                                <td class="text-muted"><?php echo htmlspecialchars($ozet); ?></td>
                                <td class="fw-extrabold text-dark"><?php echo number_format($ts['toplam_tutar'], 2); ?> TL</td>
                                <td class="text-end">
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="siparis_id" value="<?php echo $ts['id']; ?>">
                                        <input type="hidden" name="yeni_durum" value="hazirlaniyor">
                                        <button type="submit" name="durum_guncelle" class="btn btn-sm btn-light border rounded-pill px-3 fw-bold d-inline-flex align-items-center gap-1">
                                            <i class="fa-solid fa-rotate-left"></i>
                                            <span>Geri Al</span>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
let sec = 15;
setInterval(() => {
    sec--;
    if (sec <= 0) {
        location.reload();
    } else {
        const el = document.getElementById('countdownText');
        if (el) el.innerText = sec;
    }
}, 1000);
</script>
</body>
</html>