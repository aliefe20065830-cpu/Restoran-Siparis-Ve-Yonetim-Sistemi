<?php
require_once 'db.php';
require_once 'auth.php';

$aktif_personel = yetkiKontrol(['admin']);

if (isset($_GET['sil'])) {
    $sil_id = intval($_GET['sil']);
    $db->prepare("UPDATE urunler SET silindi = 1 WHERE id = ?")->execute([$sil_id]);
    header("Location: urunler.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['urun_kaydet'])) {
    $kategori_id = intval($_POST['kategori_id'] ?? 0);
    $urun_adi = trim($_POST['urun_adi'] ?? '');
    $fiyat = floatval($_POST['fiyat'] ?? 0);
    $stok = max(0, intval($_POST['stok'] ?? 0));
    $resim_adi = '';

    if (isset($_FILES['resim']) && $_FILES['resim']['error'] === 0) {
        $ext = strtolower(pathinfo($_FILES['resim']['name'], PATHINFO_EXTENSION));
        $izin_verilenler = ['jpg', 'jpeg', 'png', 'webp'];
        
        if (in_array($ext, $izin_verilenler)) {
            $resim_adi = time() . '_' . rand(1000, 9999) . '.' . $ext;
            if (!is_dir('uploads')) { mkdir('uploads', 0777, true); }
            move_uploaded_file($_FILES['resim']['tmp_name'], 'uploads/' . $resim_adi);
        }
    }

    if ($urun_adi !== '' && $kategori_id > 0 && $fiyat > 0) {
        $stmt = $db->prepare("INSERT INTO urunler (kategori_id, urun_adi, fiyat, stok_miktari, resim) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$kategori_id, $urun_adi, $fiyat, $stok, $resim_adi]);
        header("Location: urunler.php");
        exit;
    }
}

$kategoriler = $db->query("SELECT * FROM kategoriler ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
$urunler = $db->query("SELECT u.*, k.kategori_adi FROM urunler u JOIN kategoriler k ON u.kategori_id = k.id WHERE u.silindi = 0 ORDER BY u.id DESC")->fetchAll(PDO::FETCH_ASSOC);
$kasa = $db->query("SELECT * FROM kasa WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stok & Menü Yönetimi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-body: #070d17;
            --bg-body-2: #0f172a;
            --panel-bg: rgba(17, 24, 39, 0.86);
            --panel-soft: rgba(15, 23, 42, 0.72);
            --border-glow: rgba(129, 140, 248, 0.28);
            --primary-accent: #6366f1;
            --primary-accent-2: #818cf8;
            --success-accent: #34d399;
            --soft-white: #e2e8f0;
        }

        body {
            background:
                radial-gradient(circle at top left, rgba(99, 102, 241, 0.18), transparent 30%),
                radial-gradient(circle at bottom right, rgba(52, 211, 153, 0.12), transparent 32%),
                linear-gradient(180deg, var(--bg-body) 0%, var(--bg-body-2) 100%);
            color: #f1f5f9;
            font-family: 'Plus Jakarta Sans', sans-serif;
            min-height: 100vh;
        }

        .glass-nav {
            background: rgba(15, 23, 42, 0.78);
            backdrop-filter: blur(18px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            box-shadow: 0 12px 30px rgba(2, 6, 23, 0.45);
        }

        .nav-pill-btn {
            color: #cbd5e1;
            font-weight: 700;
            padding: 10px 20px;
            border-radius: 14px;
            text-decoration: none;
            transition: all 0.25s ease;
            border: 1px solid transparent;
        }

        .nav-pill-btn:hover, .nav-pill-btn.active {
            color: #ffffff;
            background: linear-gradient(135deg, rgba(99, 102, 241, 0.22), rgba(129, 140, 248, 0.08));
            border: 1px solid rgba(129, 140, 248, 0.35);
            box-shadow: 0 0 0 1px rgba(129, 140, 248, 0.2), 0 12px 24px rgba(99, 102, 241, 0.18);
        }

        .glass-card {
            background: linear-gradient(180deg, rgba(17, 24, 39, 0.9), rgba(15, 23, 42, 0.8));
            backdrop-filter: blur(18px);
            border: 1px solid var(--border-glow);
            border-radius: 26px;
            padding: 24px;
            box-shadow: 0 24px 50px rgba(2, 6, 23, 0.42), inset 0 1px 0 rgba(255,255,255,0.05);
        }

        .form-dark-input {
            background: rgba(15, 23, 42, 0.72) !important;
            border: 1px solid rgba(148, 163, 184, 0.18) !important;
            color: #ffffff !important;
            border-radius: 14px !important;
            padding: 12px 16px !important;
            box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.8);
        }

        .form-dark-input:focus {
            border-color: rgba(129, 140, 248, 0.7) !important;
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.12), inset 0 1px 2px rgba(15, 23, 42, 0.8) !important;
        }

        .custom-table {
            color: #f8fafc;
            font-size: 0.95rem;
            letter-spacing: 0.01em;
            border-collapse: separate;
            border-spacing: 0 10px;
            width: 100%;
        }

        .custom-table thead th {
            background: rgba(15, 23, 42, 0.82);
            color: #c7d2fe;
            font-weight: 800;
            border-bottom: 2px solid rgba(148, 163, 184, 0.22);
            padding: 14px;
            font-size: 0.85rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            vertical-align: middle;
        }

        .custom-table tbody tr {
            background: rgba(226, 232, 240, 0.88);
            transition: all 0.2s ease;
            box-shadow: inset 0 0 0 1px rgba(148, 163, 184, 0.12);
        }

        .custom-table tbody tr:hover {
            background: rgba(226, 232, 240, 0.96);
            transform: translateY(-1px);
        }

        .custom-table td {
            border-top: 1px solid rgba(15, 23, 42, 0.16);
            border-bottom: 1px solid rgba(15, 23, 42, 0.16);
            padding: 14px 10px;
            vertical-align: middle;
            font-weight: 700;
            color: var(--soft-white);
        }

        .custom-table td:first-child {
            border-left: 1px solid rgba(15, 23, 42, 0.16);
            border-radius: 14px 0 0 14px;
        }

        .custom-table td:last-child {
            border-right: 1px solid rgba(15, 23, 42, 0.16);
            border-radius: 0 14px 14px 0;
        }

        .custom-table .product-name {
            color: #111827 !important;
            font-weight: 800;
            font-size: 1.15rem;
            line-height: 1.2;
        }

        .custom-table .price-value {
            color: #059669 !important;
            font-weight: 800;
            font-size: 1.15rem;
            white-space: nowrap;
        }

        .custom-table .stock-badge {
            background: rgba(148, 163, 184, 0.25) !important;
            color: #111827 !important;
            border: 1px solid rgba(148, 163, 184, 0.5) !important;
            font-weight: 800;
            font-size: 0.9rem;
            padding: 0.4rem 0.75rem !important;
            white-space: nowrap;
        }

        .custom-table .category-badge {
            background: rgba(255, 255, 255, 0.15) !important;
            color: #111827 !important;
            border: 1px solid rgba(255, 255, 255, 0.25) !important;
            font-weight: 700;
            font-size: 0.9rem;
            padding: 0.4rem 0.75rem !important;
            white-space: nowrap;
        }

        .btn-outline-danger {
            border-width: 1.5px;
            border-radius: 10px;
            color: #dc2626;
            background: rgba(239, 68, 68, 0.1);
            border-color: rgba(239, 68, 68, 0.4);
            font-weight: 700;
            font-size: 0.85rem;
            white-space: nowrap;
        }

        .btn-outline-danger:hover {
            background: #dc2626;
            color: #fff;
        }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg glass-nav sticky-top py-3">
    <div class="container-fluid px-4">
        <a class="navbar-brand fw-extrabold text-white d-flex align-items-center gap-3" href="#">
            <div class="bg-primary bg-opacity-25 p-2.5 rounded-3 border border-primary border-opacity-25">
                <i class="fa-solid fa-boxes-stacked text-indigo-400 fs-4" style="color:#818cf8;"></i>
            </div>
            <span style="font-weight:800; font-size:1.25rem;">Stok Control</span>
        </a>
        
        <div class="d-flex gap-2 mx-auto">
            <a href="mutfak.php" class="nav-pill-btn"><i class="fa-solid fa-utensils me-1.5"></i> Canlı Siparişler</a>
            <a href="urunler.php" class="nav-pill-btn active"><i class="fa-solid fa-boxes-stacked me-1.5"></i> Stok & Menü</a>
            <a href="masalar.php" class="nav-pill-btn"><i class="fa-solid fa-border-all me-1.5"></i> Masalar</a>
            <a href="qr.php" class="nav-pill-btn"><i class="fa-solid fa-qrcode me-1.5"></i> QR Kodlar</a>
        </div>

        <a href="siparis.php" class="btn btn-light fw-bold rounded-4 px-4 py-2.5"><i class="fa-solid fa-mobile-screen me-1.5"></i> Müşteri Menüsü</a>
    </div>
</nav>

<div class="container-fluid px-4 py-4">
    <div class="row g-4">
        <div class="col-lg-3">
            <div class="glass-card">
                <h5 class="fw-bold text-white mb-4 d-flex align-items-center gap-2" style="font-size:1.1rem;">
                    <i class="fa-solid fa-plus-circle text-indigo-400" style="color:#818cf8;"></i> Yeni Ürün Tanımla
                </h5>
                <form method="POST" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label class="form-label small fw-bold" style="color: #ffffff;">KATEGORİ</label>
                        <select name="kategori_id" class="form-select form-dark-input" required>
                            <?php foreach($kategoriler as $k): ?>
                                <option value="<?php echo $k['id']; ?>"><?php echo htmlspecialchars($k['kategori_adi']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold" style="color: #ffffff;">ÜRÜN ADI</label>
                        <input type="text" name="urun_adi" class="form-control form-dark-input" placeholder="Örn: Özel Soslu Burger" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold" style="color: #ffffff;">FİYAT (TL)</label>
                            <input type="number" step="0.01" name="fiyat" class="form-control form-dark-input" placeholder="0.00" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold" style="color: #ffffff;">BAŞLANGIÇ STOĞU</label>
                            <input type="number" name="stok" class="form-control form-dark-input" value="50" required>
                        </div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-bold" style="color: #ffffff;">ÜRÜN GÖRSELİ</label>
                        <input type="file" name="resim" class="form-control form-dark-input" accept="image/png, image/jpeg, image/webp">
                    </div>
                    <button type="submit" name="urun_kaydet" class="btn w-100 fw-bold py-3 text-white rounded-4 shadow-lg" style="background: linear-gradient(135deg, #6366f1, #4f46e5);"><i class="fa-solid fa-check me-1.5"></i> Ürünü Sisteme Ekle</button>
                </form>
            </div>
        </div>

        <div class="col-lg-9">
            <div class="glass-card">
                <h5 class="fw-bold text-white mb-4 d-flex align-items-center gap-2" style="font-size:1.1rem;">
                    <i class="fa-solid fa-layer-group text-emerald-400" style="color:#34d399;"></i> Menü & Stok Listesi
                </h5>
                <div class="table-responsive">
                    <table class="table custom-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="width: 80px;">GÖRSEL</th>
                                <th>ÜRÜN ADI</th>
                                <th style="width: 140px;">KATEGORİ</th>
                                <th style="width: 120px;">FİYAT</th>
                                <th style="width: 130px;">STOK MİKTARI</th>
                                <th style="width: 110px;" class="text-end">İŞLEM</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($urunler as $u): ?>
                                <tr>
                                    <td>
                                        <?php if(!empty($u['resim']) && file_exists('uploads/'.$u['resim'])): ?>
                                            <img src="uploads/<?php echo $u['resim']; ?>" width="46" height="46" class="rounded-3 object-fit-cover shadow-sm">
                                        <?php else: ?>
                                            <div class="rounded-3 d-flex align-items-center justify-content-center text-muted" style="width:46px; height:46px; background:rgba(0,0,0,0.08);"><i class="fa-solid fa-burger"></i></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="product-name"><?php echo htmlspecialchars($u['urun_adi']); ?></td>
                                    <td><span class="category-badge badge rounded-pill"><?php echo htmlspecialchars($u['kategori_adi']); ?></span></td>
                                    <td class="price-value"><?php echo number_format($u['fiyat'], 2); ?> TL</td>
                                    <td><span class="stock-badge badge rounded-pill"><?php echo $u['stok_miktari']; ?> Adet</span></td>
                                    <td class="text-end">
                                        <a href="urunler.php?sil=<?php echo $u['id']; ?>" onclick="return confirm('Ürün pasife alınsın mı?')" class="btn btn-outline-danger btn-sm px-2.5 py-1.5"><i class="fa-solid fa-trash-can me-1"></i> Pasif Et</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

</body>
</html>