<?php
require_once 'db.php';
require_once 'auth.php';

$aktif_personel = yetkiKontrol(['admin', 'garson']);
$masalar = $db->query("SELECT * FROM masalar ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

$protokol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
$klasor   = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');

$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
if ($host === 'localhost' || $host === '127.0.0.1') {
    $yerel_ip = gethostbyname(gethostname());
    if ($yerel_ip && $yerel_ip !== '127.0.0.1' && filter_var($yerel_ip, FILTER_VALIDATE_IP)) {
        $host = $yerel_ip;
    }
}
$base_url = $protokol . $host . $klasor;
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RestoPlus | Masa QR Kodları</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <style>
        .mono-code {
            font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Consolas, monospace !important;
        }
        .qr-card {
            background: #ffffff;
            border-radius: 22px;
            border: 1px solid rgba(229, 231, 235, 0.95);
            padding: 22px;
            box-shadow: 0 6px 22px rgba(17, 24, 39, 0.04);
            text-align: center;
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
            scroll-margin-top: 24px;
        }
        .qr-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 14px 28px rgba(17, 24, 39, 0.08);
            border-color: #fed7aa;
        }
        .qr-card:target {
            border: 2px solid #f97316;
            box-shadow: 0 0 0 5px rgba(249, 115, 22, 0.18);
        }
        .qr-frame {
            background: #ffffff;
            border: 2px dashed #fed7aa;
            border-radius: 18px;
            padding: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin: 14px auto;
        }
        .qr-frame img {
            width: 170px;
            height: 170px;
            display: block;
            border-radius: 8px;
        }
        .qr-url-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 6px 10px;
            font-size: 0.7rem;
            color: #475569;
            word-break: break-all;
            margin-bottom: 12px;
        }
        @media print {
            .qr-card {
                box-shadow: none !important;
                border: 2px solid #11151f !important;
                break-inside: avoid;
                margin-bottom: 16px;
            }
            .qr-actions { display: none !important; }
        }
    </style>
</head>
<body>

<?php personelNavbarGetir('qr.php', 'Masa QR Kodları', 'MASA QR KODLARI & YAZDIRMA MERKEZİ'); ?>

<div class="container pb-5" style="max-width: 1280px; padding: 0 20px;">

    <!-- ÜST BİLGİ, IP AYARI & YAZDIRMA ÇUBUĞU -->
    <div class="rp-surface-card p-3 px-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3 no-print">
        <div>
            <h5 class="fw-extrabold text-dark mb-1" style="font-size: 1.12rem;">Masa Bazlı QR Menü Kodları (<?php echo count($masalar); ?> Masa)</h5>
            <p class="text-muted small mb-0">Telefon kamerasından okutulduğunda doğrudan müşteri QR menü ve kartla ödeme ekranı açılır.</p>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="input-group input-group-sm" style="width: 255px;">
                <span class="input-group-text bg-light fw-bold text-muted rounded-start-pill ps-3">IP</span>
                <input type="text" id="customHostInput" class="form-control fw-bold mono-code" value="<?php echo htmlspecialchars($host); ?>" placeholder="192.168.1.35">
                <button type="button" onclick="updateAllQrCodes()" class="btn btn-dark fw-bold rounded-end-pill px-3">Uygula</button>
            </div>

            <a href="masalar.php" class="btn btn-light border rounded-pill px-3 py-2 fw-bold small d-inline-flex align-items-center gap-2">
                <i class="fa-solid fa-arrow-left"></i>
                <span>Masalar</span>
            </a>
            <button type="button" onclick="window.print()" class="rp-primary-btn rounded-pill px-4 py-2">
                <i class="fa-solid fa-print"></i>
                <span>Yazdır</span>
            </button>
        </div>
    </div>

    <!-- MASA QR KARTLARI -->
    <div class="row g-4">
        <?php foreach ($masalar as $m): 
            $masa_id  = intval($m['id']);
            $masa_url = $base_url . '/siparis.php?masa_id=' . $masa_id . '&mod=musteri';
            $qr_img   = 'https://api.qrserver.com/v1/create-qr-code/?size=240x240&margin=6&data=' . urlencode($masa_url);
            $is_dolu  = ($m['durum'] === 'dolu');
        ?>
            <div class="col-sm-6 col-md-4 col-lg-3">
                <div class="qr-card" id="masa-<?php echo $masa_id; ?>" data-masa-id="<?php echo $masa_id; ?>">
                    <div>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="badge rounded-pill px-3 py-1 fw-bold" style="background:#11151f; color:#f97316; font-size:0.72rem;">
                                RestoPlus QR
                            </span>
                            <span class="badge rounded-pill px-2 py-1 fw-bold no-print" style="<?php echo $is_dolu ? 'background:#fef2f2; color:#dc2626;' : 'background:#ecfdf5; color:#059669;'; ?> font-size:0.68rem;">
                                <?php echo $is_dolu ? 'Dolu' : 'Müsait'; ?>
                            </span>
                        </div>

                        <h5 class="fw-extrabold text-dark mt-3 mb-0" style="font-size: 1.25rem;">
                            <?php echo htmlspecialchars($m['masa_no']); ?>
                        </h5>
                        <small class="text-muted fw-semibold">Menüyü açmak için kamerayı okutun</small>

                        <div class="qr-frame">
                            <img class="qr-img" src="<?php echo htmlspecialchars($qr_img); ?>" alt="<?php echo htmlspecialchars($m['masa_no']); ?> QR">
                        </div>
                    </div>

                    <div class="qr-actions">
                        <div class="qr-url-box qr-url-text mono-code">
                            <?php echo htmlspecialchars($host . $klasor . '/siparis.php?masa_id=' . $masa_id . '&mod=musteri'); ?>
                        </div>

                        <div class="d-grid gap-2">
                            <a href="siparis.php?masa_id=<?php echo $masa_id; ?>&mod=musteri" target="_blank" class="btn btn-dark fw-bold rounded-3 py-2 small d-flex align-items-center justify-content-center gap-2">
                                <i class="fa-solid fa-mobile-screen-button text-warning"></i>
                                <span>Müşteri Menüsünü Aç</span>
                            </a>
                            <button type="button" class="btn btn-sm btn-light border fw-bold rounded-3 py-2 d-flex align-items-center justify-content-center gap-2 copy-btn" data-url="<?php echo htmlspecialchars($masa_url); ?>" onclick="copyQrLink(this)">
                                <i class="fa-regular fa-copy"></i>
                                <span>Linki Kopyala</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
const protokol = <?php echo json_encode($protokol); ?>;
const klasor   = <?php echo json_encode($klasor); ?>;

function updateAllQrCodes() {
    const newHost = document.getElementById('customHostInput').value.trim();
    if (!newHost) return;

    document.querySelectorAll('.qr-card').forEach(card => {
        const masaId  = card.getAttribute('data-masa-id');
        const fullUrl = protokol + newHost + klasor + '/siparis.php?masa_id=' + masaId + '&mod=musteri';

        card.querySelector('.qr-img').src = 'https://api.qrserver.com/v1/create-qr-code/?size=240x240&margin=6&data=' + encodeURIComponent(fullUrl);
        card.querySelector('.qr-url-text').innerText = newHost + klasor + '/siparis.php?masa_id=' + masaId + '&mod=musteri';
        card.querySelector('.copy-btn').setAttribute('data-url', fullUrl);
    });
}

function copyQrLink(btn) {
    const url = btn.getAttribute('data-url');
    navigator.clipboard.writeText(url).then(() => {
        const oldHtml = btn.innerHTML;
        btn.innerHTML = '<i class="fa-solid fa-check text-success"></i><span class="text-success">Kopyalandı!</span>';
        setTimeout(() => { btn.innerHTML = oldHtml; }, 1600);
    });
}
</script>
</body>
</html>