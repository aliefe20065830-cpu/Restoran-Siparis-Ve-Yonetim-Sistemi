<?php
require_once 'db.php';
require_once 'auth.php';

$aktif_personel = yetkiKontrol(['admin', 'garson']);
$is_admin = ($aktif_personel['rol'] === 'admin');
$mesaj = '';
$mesaj_tip = 'success';

// Mutfak ekranı gizleme sütunu (masa boşaltıldığında eski siparişlerin mutfaktan düşmesi için)
try {
    $db->exec("ALTER TABLE siparisler ADD COLUMN mutfak_gizle TINYINT(1) NOT NULL DEFAULT 0");
} catch (Exception $e) {
    // Sütun zaten mevcutsa devam et
}

// Manuel Masa Boşaltma
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['masa_bosalt'])) {
    $masa_id = intval($_POST['masa_id'] ?? 0);
    if ($masa_id > 0) {
        $db->prepare("UPDATE masalar SET durum = 'bos' WHERE id = ?")->execute([$masa_id]);
        $db->prepare("UPDATE siparisler 
                      SET durum = 'tamamlandi', mutfak_gizle = 1 
                      WHERE masa_id = ? AND (durum IN ('bekliyor', 'hazirlaniyor') OR mutfak_gizle = 0)")
           ->execute([$masa_id]);
        $mesaj = "Masa manuel olarak boşaltıldı ve ilgili siparişler mutfak ekranından kapatıldı.";
    }
}

// Sadece Admin: Yeni Masa Ekleme
if ($is_admin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['masa_ekle'])) {
    $masa_no = trim($_POST['masa_no'] ?? '');
    if ($masa_no !== '') {
        $db->prepare("INSERT INTO masalar (masa_no, durum) VALUES (?, 'bos')")->execute([$masa_no]);
        $mesaj = htmlspecialchars($masa_no) . " eklendi.";
    }
}

// Sadece Admin: Boş Masayı Silme
if ($is_admin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['masa_sil'])) {
    $masa_id = intval($_POST['masa_id'] ?? 0);
    $chk = $db->prepare("SELECT durum FROM masalar WHERE id = ?");
    $chk->execute([$masa_id]);
    if ($chk->fetchColumn() === 'bos') {
        $db->prepare("DELETE FROM masalar WHERE id = ?")->execute([$masa_id]);
        $mesaj = "Masa silindi.";
    } else {
        $mesaj = "Dolu masa silinemez! Önce masayı boşaltın.";
        $mesaj_tip = "danger";
    }
}

$masalar = $db->query("SELECT * FROM masalar ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

$dolu_sayisi   = count(array_filter($masalar, fn($m) => $m['durum'] === 'dolu'));
$bos_sayisi    = count($masalar) - $dolu_sayisi;
$doluluk_yuzde = count($masalar) > 0 ? round(($dolu_sayisi / count($masalar)) * 100) : 0;
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RestoPlus | Masalar & Kasa Yönetimi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .mesa-card {
            background: #ffffff;
            border-radius: 22px;
            border: 1px solid rgba(229, 231, 235, 0.95);
            padding: 20px;
            box-shadow: 0 6px 22px rgba(17, 24, 39, 0.04);
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            position: relative;
            overflow: hidden;
        }
        .mesa-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 14px 28px rgba(17, 24, 39, 0.08);
        }
        .mesa-card.dolu {
            border-color: #fecaca;
            background: linear-gradient(180deg, #fff5f5 0%, #ffffff 36%);
        }
        .mesa-card.dolu::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 4px;
            background: linear-gradient(90deg, #ef4444, #f97316);
        }
        .mesa-card.bos::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 4px;
            background: linear-gradient(90deg, #10b981, #34d399);
        }
        .mesa-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 16px;
        }
        .mesa-title-wrap {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .mesa-icon-badge {
            width: 44px;
            height: 44px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            flex-shrink: 0;
        }
        .adisyon-box {
            background: #ffffff;
            border: 1px solid #fee2e2;
            border-radius: 15px;
            padding: 13px 15px;
            margin-bottom: 16px;
            box-shadow: 0 2px 8px rgba(239, 68, 68, 0.04);
        }
        .adisyon-link {
            transition: color 0.15s ease;
        }
        .adisyon-link:hover {
            color: #ea580c !important;
        }
        .bos-info-box {
            background: #f8fafc;
            border: 1px dashed #cbd5e1;
            border-radius: 15px;
            padding: 14px 15px;
            margin-bottom: 16px;
            color: #64748b;
            font-size: 0.81rem;
            line-height: 1.5;
        }
        .btn-bosalt {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: #ffffff;
            border: none;
            border-radius: 13px;
            padding: 10px 14px;
            font-weight: 800;
            font-size: 0.85rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow: 0 6px 14px rgba(239, 68, 68, 0.22);
            transition: all 0.2s;
        }
        .btn-bosalt:hover {
            background: linear-gradient(135deg, #dc2626, #b91c1c);
            color: #ffffff;
            transform: translateY(-1px);
        }
        .btn-kasa {
            background: #11151f;
            color: #ffffff;
            border: none;
            border-radius: 13px;
            padding: 10px 14px;
            font-weight: 800;
            font-size: 0.85rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow: 0 6px 14px rgba(17, 21, 31, 0.15);
            transition: all 0.2s;
        }
        .btn-kasa:hover {
            background: #f97316;
            color: #ffffff;
            transform: translateY(-1px);
        }
        .btn-sub-card {
            border-radius: 12px;
            padding: 8px 12px;
            font-size: 0.81rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
        }
    </style>
</head>
<body>

<?php personelNavbarGetir('masalar.php', 'Masalar & Kasa', 'SALON & KASA OPERASYONU'); ?>

<div class="container pb-5" style="max-width: 1280px; padding: 0 20px;">

    <?php if ($mesaj !== ''): ?>
        <div class="alert alert-<?php echo $mesaj_tip; ?> border-0 rounded-4 shadow-sm fw-bold small mb-4">
            <i class="fa-solid <?php echo ($mesaj_tip === 'success') ? 'fa-circle-check' : 'fa-circle-exclamation'; ?> me-2"></i>
            <?php echo $mesaj; ?>
        </div>
    <?php endif; ?>

    <!-- ÜST DURUM & ÖZET BARI -->
    <div class="rp-surface-card p-3 px-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div class="d-flex flex-wrap align-items-center gap-3">
            <div>
                <h5 class="fw-extrabold text-dark mb-1" style="font-size: 1.12rem;">Salon & Masa Durumları</h5>
                <p class="text-muted small mb-0">Müşterisi kalkan masaları buradan manuel boşaltabilirsiniz</p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge rounded-pill px-3 py-2 fw-bold d-inline-flex align-items-center gap-2" style="background:#ecfdf5; color:#059669; border:1px solid #a7f3d0; font-size:0.78rem;">
                    <span class="live-dot-sm"></span> Müsait: <?php echo $bos_sayisi; ?>
                </span>
                <span class="badge rounded-pill px-3 py-2 fw-bold" style="background:#fef2f2; color:#dc2626; border:1px solid #fecaca; font-size:0.78rem;">
                    ● Dolu: <?php echo $dolu_sayisi; ?>
                </span>
                <span class="badge rounded-pill px-3 py-2 fw-bold bg-light text-dark border" style="font-size:0.78rem;">
                    Doluluk: %<?php echo $doluluk_yuzde; ?>
                </span>
            </div>
        </div>

        <?php if ($is_admin): ?>
            <form method="POST" class="d-flex align-items-center gap-2">
                <input type="text" name="masa_no" class="form-control form-control-sm rounded-pill px-3 bg-light border" style="height: 38px;" placeholder="Örn: Masa 11" required>
                <button type="submit" name="masa_ekle" class="btn btn-sm btn-dark rounded-pill px-3 fw-bold text-nowrap d-inline-flex align-items-center gap-2" style="height: 38px;">
                    <i class="fa-solid fa-plus text-warning"></i>
                    <span>Masa Ekle</span>
                </button>
            </form>
        <?php endif; ?>
    </div>

    <!-- MASA KARTLARI -->
    <div class="row g-4">
        <?php foreach ($masalar as $m): 
            $is_dolu = ($m['durum'] === 'dolu');
            $son_siparis = null;
            if ($is_dolu) {
                $s_stmt = $db->prepare("SELECT * FROM siparisler WHERE masa_id = ? AND durum != 'taslak' ORDER BY id DESC LIMIT 1");
                $s_stmt->execute([$m['id']]);
                $son_siparis = $s_stmt->fetch(PDO::FETCH_ASSOC);
            }
        ?>
            <div class="col-sm-6 col-md-4 col-lg-3">
                <div class="mesa-card <?php echo $is_dolu ? 'dolu' : 'bos'; ?>">
                    <div>
                        <div class="mesa-header">
                            <div class="mesa-title-wrap">
                                <div class="mesa-icon-badge" style="<?php echo $is_dolu ? 'background:#fee2e2; color:#dc2626;' : 'background:#ecfdf5; color:#059669;'; ?>">
                                    <i class="fa-solid <?php echo $is_dolu ? 'fa-utensils' : 'fa-chair'; ?>"></i>
                                </div>
                                <div style="line-height: 1.25;">
                                    <h5 class="fw-extrabold text-dark mb-0" style="font-size: 1.08rem;"><?php echo htmlspecialchars($m['masa_no']); ?></h5>
                                    <small class="text-muted fw-semibold" style="font-size: 0.76rem;">Kod #<?php echo $m['id']; ?></small>
                                </div>
                            </div>

                            <?php if ($is_dolu): ?>
                                <span class="badge bg-danger rounded-pill px-3 py-1 fw-bold" style="font-size:0.7rem;">DOLU</span>
                            <?php else: ?>
                                <span class="badge rounded-pill px-3 py-1 fw-bold" style="background:#ecfdf5; color:#059669; border:1px solid #a7f3d0; font-size:0.7rem;">MÜSAİT</span>
                            <?php endif; ?>
                        </div>

                        <?php if ($is_dolu && $son_siparis): 
                            $durum_etiket = [
                                'bekliyor'     => ['Mutfakta Bekliyor', 'background:#fff7ed; color:#ea580c; border:1px solid #fed7aa;'],
                                'hazirlaniyor' => ['Hazırlanıyor', 'background:#e0f2fe; color:#0284c7; border:1px solid #bae6fd;'],
                                'tamamlandi'   => ['Servis Edildi', 'background:#ecfdf5; color:#059669; border:1px solid #a7f3d0;']
                            ][$son_siparis['durum']] ?? ['Aktif', 'background:#f3f4f6; color:#374151;'];
                        ?>
                            <div class="adisyon-box">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <a href="fis.php?id=<?php echo $son_siparis['id']; ?>&kaynak=masalar" class="text-decoration-none text-muted fw-bold d-inline-flex align-items-center gap-1 adisyon-link" style="font-size: 0.76rem;" title="Termal Fişi Görüntüle">
                                        <i class="fa-solid fa-receipt text-warning"></i>
                                        <span>Adisyon #<?php echo $son_siparis['id']; ?></span>
                                    </a>
                                    <span class="badge rounded-pill fw-bold" style="<?php echo $durum_etiket[1]; ?> font-size:0.66rem;"><?php echo $durum_etiket[0]; ?></span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="fw-extrabold text-dark" style="font-size: 1.18rem;"><?php echo number_format($son_siparis['toplam_tutar'], 2); ?> <small style="font-size: 0.85rem; font-weight: 700;">TL</small></span>
                                    <span class="text-success fw-bold d-inline-flex align-items-center gap-1" style="font-size:0.76rem;">
                                        <i class="fa-solid fa-circle-check"></i> Ödendi
                                    </span>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="bos-info-box">
                                Masa şu an boş. QR menüden müşteri siparişi veya kasadan nakit sipariş açılabilir.
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="d-grid gap-2">
                        <?php if ($is_dolu): ?>
                            <form method="POST" onsubmit="return confirm('<?php echo htmlspecialchars($m['masa_no'], ENT_QUOTES); ?> boşaltılsın mı?');">
                                <input type="hidden" name="masa_id" value="<?php echo $m['id']; ?>">
                                <button type="submit" name="masa_bosalt" class="btn-bosalt w-100">
                                    <i class="fa-solid fa-broom"></i>
                                    <span>Masayı Boşalt</span>
                                </button>
                            </form>
                            <div class="d-flex align-items-center gap-2">
                                <a href="siparis.php?masa_id=<?php echo $m['id']; ?>&mod=kasa" class="btn btn-light border btn-sub-card text-dark flex-grow-1">
                                    <i class="fa-solid fa-plus text-warning"></i>
                                    <span>Ek Sipariş (Nakit)</span>
                                </a>
                                <a href="qr.php#masa-<?php echo $m['id']; ?>" class="btn btn-light border btn-sub-card text-dark px-3" title="Bu Masanın QR Kodunu Gör">
                                    <i class="fa-solid fa-qrcode text-warning"></i>
                                </a>
                            </div>
                        <?php else: ?>
                            <a href="siparis.php?masa_id=<?php echo $m['id']; ?>&mod=kasa" class="btn-kasa text-decoration-none">
                                <i class="fa-solid fa-cash-register text-warning"></i>
                                <span>Kasadan Nakit Sipariş</span>
                            </a>
                            <div class="d-flex align-items-center gap-2">
                                <a href="qr.php#masa-<?php echo $m['id']; ?>" class="btn btn-light border btn-sub-card flex-grow-1 text-dark">
                                    <i class="fa-solid fa-qrcode text-warning"></i>
                                    <span>Masa QR Kodu</span>
                                </a>
                                <?php if ($is_admin): ?>
                                    <form method="POST" onsubmit="return confirm('Bu masayı silmek istediğinize emin misiniz?');">
                                        <input type="hidden" name="masa_id" value="<?php echo $m['id']; ?>">
                                        <button type="submit" name="masa_sil" class="btn btn-light border btn-sub-card text-danger px-3" title="Masayı Sil">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>