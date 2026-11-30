<?php
require_once 'db.php';
require_once 'auth.php';

$aktif_personel = yetkiKontrol(['admin']);
$mesaj = '';
$mesaj_tip = 'success';

function adminUrunGorsel($u) {
    if (!empty($u['resim'])) {
        if (strpos($u['resim'], 'http://') === 0 || strpos($u['resim'], 'https://') === 0) {
            return $u['resim'];
        }
        if (file_exists('uploads/' . $u['resim'])) {
            return 'uploads/' . $u['resim'];
        }
    }
    return 'https://images.unsplash.com/photo-1555939594-58d7cb561ad1?auto=format&fit=crop&w=200&q=75';
}

// 1. Yeni Kategori Ekleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kategori_ekle'])) {
    $kat_adi = trim($_POST['kategori_adi'] ?? '');
    if ($kat_adi !== '') {
        $db->prepare("INSERT INTO kategoriler (kategori_adi) VALUES (?)")->execute([$kat_adi]);
        $mesaj = "'" . htmlspecialchars($kat_adi) . "' kategorisi eklendi.";
    }
}

// 2. Yeni Ürün Ekleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['urun_ekle'])) {
    $urun_adi     = trim($_POST['urun_adi'] ?? '');
    $kategori_id  = intval($_POST['kategori_id'] ?? 0);
    $fiyat        = floatval($_POST['fiyat'] ?? 0);
    $stok_miktari = max(0, intval($_POST['stok_miktari'] ?? 0));
    $resim_yolu   = trim($_POST['resim_url'] ?? '');

    if (!empty($_FILES['resim_dosya']['name']) && $_FILES['resim_dosya']['error'] === UPLOAD_ERR_OK) {
        if (!is_dir('uploads')) {
            mkdir('uploads', 0777, true);
        }
        $uzanti = strtolower(pathinfo($_FILES['resim_dosya']['name'], PATHINFO_EXTENSION));
        if (in_array($uzanti, ['jpg', 'jpeg', 'png', 'webp'])) {
            $yeni_ad = 'urun_' . time() . '_' . rand(100, 999) . '.' . $uzanti;
            if (move_uploaded_file($_FILES['resim_dosya']['tmp_name'], 'uploads/' . $yeni_ad)) {
                $resim_yolu = $yeni_ad;
            }
        }
    }

    if ($urun_adi !== '' && $kategori_id > 0 && $fiyat > 0) {
        $ins = $db->prepare("INSERT INTO urunler (kategori_id, urun_adi, fiyat, stok_miktari, resim, silindi) VALUES (?, ?, ?, ?, ?, 0)");
        $ins->execute([$kategori_id, $urun_adi, $fiyat, $stok_miktari, $resim_yolu]);
        $mesaj = htmlspecialchars($urun_adi) . " menüye eklendi.";
    } else {
        $mesaj = "Lütfen ürün adı, kategori ve geçerli bir fiyat girin.";
        $mesaj_tip = "danger";
    }
}

// 3. Hızlı Stok Ekleme (+10)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hizli_stok_ekle'])) {
    $urun_id = intval($_POST['urun_id'] ?? 0);
    $eklenen = max(1, intval($_POST['eklenen_adet'] ?? 10));
    if ($urun_id > 0) {
        $db->prepare("UPDATE urunler SET stok_miktari = stok_miktari + ? WHERE id = ?")->execute([$eklenen, $urun_id]);
        $mesaj = "Stok +" . $eklenen . " adet artırıldı.";
    }
}

// 4. Ürün Fiyat & Stok Güncelleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['urun_guncelle'])) {
    $urun_id      = intval($_POST['urun_id'] ?? 0);
    $yeni_fiyat   = floatval($_POST['fiyat'] ?? 0);
    $yeni_stok    = max(0, intval($_POST['stok_miktari'] ?? 0));

    if ($urun_id > 0 && $yeni_fiyat > 0) {
        $db->prepare("UPDATE urunler SET fiyat = ?, stok_miktari = ? WHERE id = ?")->execute([$yeni_fiyat, $yeni_stok, $urun_id]);
        $mesaj = "Ürün fiyat ve stok bilgisi güncellendi.";
    }
}

// 5. Ürün Silme (Soft Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['urun_sil'])) {
    $urun_id = intval($_POST['urun_id'] ?? 0);
    if ($urun_id > 0) {
        $db->prepare("UPDATE urunler SET silindi = 1 WHERE id = ?")->execute([$urun_id]);
        $mesaj = "Ürün menüden kaldırıldı.";
    }
}

// 6. Bağış Havuzu Teslim Et & Sıfırla
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bagis_sifirla'])) {
    $db->query("UPDATE kasa SET toplam_bagis_bakiye = 0 WHERE id = 1");
    $mesaj = "Bağış havuzu teslim edildi olarak işaretlendi ve sıfırlandı.";
}

$kasa = $db->query("SELECT * FROM kasa WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
$restoran_bakiye = floatval($kasa['toplam_restoran_bakiye'] ?? 0);
$bagis_bakiye    = floatval($kasa['toplam_bagis_bakiye'] ?? 0);

$toplam_siparis_sayisi = intval($db->query("SELECT COUNT(*) FROM siparisler WHERE durum != 'taslak'")->fetchColumn());
$kategoriler = $db->query("SELECT * FROM kategoriler ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
$urunler = $db->query("SELECT u.*, k.kategori_adi 
                       FROM urunler u 
                       LEFT JOIN kategoriler k ON u.kategori_id = k.id 
                       WHERE u.silindi = 0 
                       ORDER BY u.kategori_id ASC, u.id ASC")->fetchAll(PDO::FETCH_ASSOC);

$kritik_stoklar = array_filter($urunler, fn($u) => intval($u['stok_miktari']) <= 5);

$son_siparisler = $db->query("SELECT s.*, m.masa_no 
                              FROM siparisler s 
                              LEFT JOIN masalar m ON s.masa_id = m.id 
                              WHERE s.durum != 'taslak' 
                              ORDER BY s.id DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RestoPlus | Yönetici Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .kpi-card {
            border-radius: 24px;
            padding: 24px;
            color: #ffffff;
            height: 100%;
            position: relative;
            overflow: hidden;
            box-shadow: 0 12px 28px rgba(17, 21, 31, 0.12);
            transition: transform 0.2s ease;
        }
        .kpi-card:hover { transform: translateY(-2px); }
        .kpi-icon-circle {
            width: 48px;
            height: 48px;
            border-radius: 16px;
            background: rgba(255, 255, 255, 0.12);
            backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.16);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            flex-shrink: 0;
        }
        .admin-prod-thumb {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            object-fit: cover;
            flex-shrink: 0;
            border: 1px solid #e5e7eb;
            background: #fff7ed;
        }
        .modern-input {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 13px;
            padding: 9px 13px;
            font-size: 0.86rem;
            transition: all 0.2s;
        }
        .modern-input:focus {
            background-color: #ffffff;
            border-color: #f97316;
            box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.15);
        }
        .fis-table-link {
            transition: color 0.15s ease;
        }
        .fis-table-link:hover {
            color: #ea580c !important;
        }
    </style>
</head>
<body>

<?php personelNavbarGetir('admin.php', 'Menü, Stok & Rapor', 'FİNANS, STOK & MENÜ YÖNETİMİ'); ?>

<div class="container pb-5" style="max-width: 1280px; padding: 0 20px;">

    <?php if ($mesaj !== ''): ?>
        <div class="alert alert-<?php echo $mesaj_tip; ?> border-0 rounded-4 shadow-sm fw-bold small mb-4">
            <i class="fa-solid <?php echo ($mesaj_tip === 'success') ? 'fa-circle-check' : 'fa-circle-exclamation'; ?> me-2"></i>
            <?php echo $mesaj; ?>
        </div>
    <?php endif; ?>

    <!-- ÜST KPI KARTLARI -->
    <div class="row g-4 mb-4">
        <div class="col-md-4">
            <div class="kpi-card" style="background: radial-gradient(circle at 90% 10%, rgba(249,115,22,0.28) 0%, transparent 50%), linear-gradient(135deg, #11151f, #1e293b);">
                <div class="d-flex justify-content-between align-items-start mb-3">
                    <div>
                        <span class="small text-white-50 fw-bold text-uppercase" style="letter-spacing:0.04em;">Restoran Net Cirosu</span>
                        <div class="fs-2 fw-extrabold mt-1"><?php echo number_format($restoran_bakiye, 2); ?> <small class="fs-5">TL</small></div>
                    </div>
                    <div class="kpi-icon-circle text-warning"><i class="fa-solid fa-wallet"></i></div>
                </div>
                <span class="badge rounded-pill px-3 py-2" style="background:rgba(255,255,255,0.08); color:#e5e7eb; font-size:0.74rem;">
                    <i class="fa-solid fa-receipt text-warning me-1"></i> Toplam <?php echo $toplam_siparis_sayisi; ?> ödenmiş adisyon
                </span>
            </div>
        </div>

        <div class="col-md-4">
            <div class="kpi-card" style="background: radial-gradient(circle at 90% 10%, rgba(255,255,255,0.2) 0%, transparent 50%), linear-gradient(135deg, #065f46, #10b981);">
                <div class="d-flex justify-content-between align-items-start mb-3">
                    <div>
                        <span class="small text-white-50 fw-bold text-uppercase" style="letter-spacing:0.04em;">Gönüllü Bağış Havuzu</span>
                        <div class="fs-2 fw-extrabold mt-1"><?php echo number_format($bagis_bakiye, 2); ?> <small class="fs-5">TL</small></div>
                    </div>
                    <div class="kpi-icon-circle text-white"><i class="fa-solid fa-hand-holding-heart"></i></div>
                </div>
                <div>
                    <?php if ($bagis_bakiye > 0): ?>
                        <form method="POST" onsubmit="return confirm('Biriken bağış bakiyesi teslim edildi olarak sıfırlansın mı?');">
                            <button type="submit" name="bagis_sifirla" class="btn btn-sm btn-light text-success fw-extrabold rounded-pill px-3 py-1 shadow-sm">
                                <i class="fa-solid fa-check me-1"></i> Teslim Et & Sıfırla
                            </button>
                        </form>
                    <?php else: ?>
                        <span class="badge rounded-pill px-3 py-2" style="background:rgba(255,255,255,0.14); color:#ffffff; font-size:0.74rem;">
                            Para üstü yuvarlama bağışları burada birikir
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="kpi-card" style="background: radial-gradient(circle at 90% 10%, rgba(255,255,255,0.22) 0%, transparent 50%), linear-gradient(135deg, #ea580c, #f97316);">
                <div class="d-flex justify-content-between align-items-start mb-3">
                    <div>
                        <span class="small text-white-50 fw-bold text-uppercase" style="letter-spacing:0.04em;">Aktif Menü & Stok</span>
                        <div class="fs-2 fw-extrabold mt-1"><?php echo count($urunler); ?> <small class="fs-5">Çeşit</small></div>
                    </div>
                    <div class="kpi-icon-circle text-white"><i class="fa-solid fa-boxes-stacked"></i></div>
                </div>
                <span class="badge rounded-pill px-3 py-2" style="background:rgba(17,21,31,0.22); color:#ffffff; font-size:0.74rem;">
                    <?php echo count($kritik_stoklar) > 0 ? ('⚠️ ' . count($kritik_stoklar) . ' ürün kritik stokta!') : '✅ Tüm ürün stokları yeterli'; ?>
                </span>
            </div>
        </div>
    </div>

    <!-- KRİTİK STOK UYARI MERKEZİ -->
    <?php if (!empty($kritik_stoklar)): ?>
        <div class="rp-surface-card p-4 mb-4" style="border-left: 5px solid #ef4444;">
            <h6 class="fw-extrabold text-danger mb-3">
                <i class="fa-solid fa-triangle-exclamation me-2"></i>Kritik Stok Uyarıları (5 Adet ve Altı)
            </h6>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($kritik_stoklar as $ks): ?>
                    <form method="POST" class="d-inline-flex align-items-center gap-2 bg-light border rounded-pill px-3 py-2">
                        <input type="hidden" name="urun_id" value="<?php echo $ks['id']; ?>">
                        <input type="hidden" name="eklenen_adet" value="10">
                        <span class="fw-bold small text-dark"><?php echo htmlspecialchars($ks['urun_adi']); ?></span>
                        <span class="badge <?php echo ($ks['stok_miktari'] == 0) ? 'bg-danger' : 'bg-warning text-dark'; ?> rounded-pill">
                            Kalan: <?php echo intval($ks['stok_miktari']); ?>
                        </span>
                        <button type="submit" name="hizli_stok_ekle" class="btn btn-sm btn-dark rounded-pill py-0 px-2 fw-bold" style="font-size: 0.72rem;">
                            +10 Ekle
                        </button>
                    </form>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="row g-4 mb-4">
        <!-- SOL: KATEGORİ & YENİ ÜRÜN EKLEME -->
        <div class="col-lg-4">
            <div class="rp-surface-card p-4 mb-4">
                <h6 class="fw-extrabold text-dark mb-3">
                    <i class="fa-solid fa-folder-plus text-warning me-2"></i>Yeni Kategori Ekle
                </h6>
                <form method="POST" class="d-flex gap-2">
                    <input type="text" name="kategori_adi" class="form-control modern-input" placeholder="Kategori adı..." required>
                    <button type="submit" name="kategori_ekle" class="btn btn-dark fw-bold rounded-3 px-3">Ekle</button>
                </form>
            </div>

            <div class="rp-surface-card p-4">
                <h6 class="fw-extrabold text-dark mb-3 pb-2 border-bottom">
                    <i class="fa-solid fa-plus-circle text-warning me-2"></i>Menüye Yeni Ürün Ekle
                </h6>
                <form method="POST" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Ürün Adı</label>
                        <input type="text" name="urun_adi" class="form-control modern-input" placeholder="Örn: Karışık Izgara" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Kategori</label>
                        <select name="kategori_id" class="form-select modern-input" required>
                            <?php foreach ($kategoriler as $k): ?>
                                <option value="<?php echo $k['id']; ?>"><?php echo htmlspecialchars($k['kategori_adi']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold text-muted">Fiyat (TL)</label>
                            <input type="number" step="0.01" min="1" name="fiyat" class="form-control modern-input" placeholder="250.00" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold text-muted">Başlangıç Stok</label>
                            <input type="number" min="0" name="stok_miktari" class="form-control modern-input" value="25" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Fotoğraf Yükle (uploads/)</label>
                        <input type="file" name="resim_dosya" accept="image/*" class="form-control form-control-sm modern-input">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">veya Görsel URL (İsteğe Bağlı)</label>
                        <input type="text" name="resim_url" class="form-control form-control-sm modern-input" placeholder="https://...">
                    </div>
                    <button type="submit" name="urun_ekle" class="rp-primary-btn w-100">
                        <i class="fa-solid fa-check"></i>
                        <span>Ürünü Kaydet</span>
                    </button>
                </form>
            </div>
        </div>

        <!-- SAĞ: MEVCUT ÜRÜNLER, FİYAT & STOK YÖNETİMİ -->
        <div class="col-lg-8">
            <div class="rp-surface-card p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
                    <h6 class="fw-extrabold text-dark mb-0">
                        <i class="fa-solid fa-utensils text-warning me-2"></i>Menü & Stok Listesi (<?php echo count($urunler); ?>)
                    </h6>
                    <div class="position-relative" style="min-width: 240px;">
                        <i class="fa-solid fa-magnifying-glass text-muted position-absolute" style="left:14px; top:50%; transform:translateY(-50%); font-size:0.8rem;"></i>
                        <input type="text" id="adminProductSearch" class="form-control form-control-sm bg-light border rounded-pill ps-5 pe-3" style="height: 36px;" placeholder="Ürün veya kategori ara..." onkeyup="filterAdminTable()">
                    </div>
                </div>

                <div class="table-responsive" style="max-height: 600px; overflow-y: auto;">
                    <table class="table align-middle mb-0 small" id="adminProductTable">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th>Ürün</th>
                                <th>Kategori</th>
                                <th style="width: 115px;">Fiyat (TL)</th>
                                <th style="width: 95px;">Stok</th>
                                <th class="text-end">İşlem</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($urunler as $u): ?>
                                <tr data-search="<?php echo htmlspecialchars(mb_strtolower($u['urun_adi'] . ' ' . ($u['kategori_adi'] ?? ''), 'UTF-8')); ?>">
                                    <td>
                                        <div class="d-flex align-items-center gap-3">
                                            <img src="<?php echo htmlspecialchars(adminUrunGorsel($u)); ?>" class="admin-prod-thumb" alt="" onerror="this.style.display='none'">
                                            <span class="fw-bold text-dark"><?php echo htmlspecialchars($u['urun_adi']); ?></span>
                                        </div>
                                    </td>
                                    <td><span class="badge bg-light text-secondary border rounded-pill px-3 py-1"><?php echo htmlspecialchars($u['kategori_adi'] ?? '-'); ?></span></td>
                                    <td>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="urun_id" value="<?php echo $u['id']; ?>">
                                            <input type="number" step="0.01" name="fiyat" value="<?php echo htmlspecialchars($u['fiyat']); ?>" class="form-control form-control-sm modern-input fw-bold">
                                    </td>
                                    <td>
                                            <input type="number" name="stok_miktari" value="<?php echo intval($u['stok_miktari']); ?>" class="form-control form-control-sm modern-input fw-bold <?php echo ($u['stok_miktari'] <= 5) ? 'text-danger' : ''; ?>">
                                    </td>
                                    <td class="text-end text-nowrap">
                                            <button type="submit" name="urun_guncelle" class="btn btn-sm btn-dark rounded-3 px-2" title="Kaydet">
                                                <i class="fa-solid fa-floppy-disk text-warning"></i>
                                            </button>
                                        </form>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Bu ürünü menüden kaldırmak istediğinize emin misiniz?');">
                                            <input type="hidden" name="urun_id" value="<?php echo $u['id']; ?>">
                                            <button type="submit" name="urun_sil" class="btn btn-sm btn-light border rounded-3 text-danger px-2" title="Menüden Kaldır">
                                                <i class="fa-solid fa-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- SON ÖDENMİŞ ADİSYONLAR -->
    <div class="rp-surface-card p-4">
        <h6 class="fw-extrabold text-dark mb-3 pb-2 border-bottom">
            <i class="fa-solid fa-receipt text-warning me-2"></i>Son Tamamlanan Ödemeler & Bağış Kayıtları
        </h6>
        <div class="table-responsive">
            <table class="table align-middle mb-0 small">
                <thead>
                    <tr class="text-muted border-bottom">
                        <th>Adisyon #</th>
                        <th>Masa</th>
                        <th>Durum</th>
                        <th>Yemek Tutarı</th>
                        <th>Gönüllü Bağış</th>
                        <th>Toplam Tahsilat</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($son_siparisler as $ss): 
                        $yemek_t = floatval($ss['toplam_tutar']);
                        $bagis_t = floatval($ss['bagis_tutari'] ?? 0);
                    ?>
                        <tr>
                            <td class="fw-bold">
                                <a href="fis.php?id=<?php echo $ss['id']; ?>&kaynak=admin" class="text-decoration-none text-dark d-inline-flex align-items-center gap-1 fis-table-link" title="Termal Fişi Görüntüle">
                                    <i class="fa-solid fa-receipt text-warning"></i>
                                    <span>#<?php echo $ss['id']; ?></span>
                                </a>
                            </td>
                            <td><span class="badge bg-dark rounded-pill px-3"><?php echo htmlspecialchars($ss['masa_no'] ?? ('Masa #' . $ss['masa_id'])); ?></span></td>
                            <td><span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3"><?php echo htmlspecialchars($ss['durum']); ?></span></td>
                            <td class="fw-semibold"><?php echo number_format($yemek_t, 2); ?> TL</td>
                            <td class="text-success fw-bold">+<?php echo number_format($bagis_t, 2); ?> TL</td>
                            <td class="fw-extrabold text-dark"><?php echo number_format($yemek_t + $bagis_t, 2); ?> TL</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function filterAdminTable() {
    const q = document.getElementById('adminProductSearch').value.toLowerCase().trim();
    document.querySelectorAll('#adminProductTable tbody tr').forEach(tr => {
        const txt = tr.getAttribute('data-search') || '';
        tr.style.display = (q === '' || txt.includes(q)) ? '' : 'none';
    });
}
</script>
</body>
</html>