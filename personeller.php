<?php
require_once 'db.php';
require_once 'auth.php';

$aktif_personel = yetkiKontrol(['admin']);
$mesaj = '';
$mesaj_tip = 'success';

function aktifAdminSayisi($db) {
    return intval($db->query("SELECT COUNT(*) FROM personeller WHERE rol = 'admin' AND aktif = 1")->fetchColumn());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['personel_ekle'])) {
    $ad_soyad = trim($_POST['ad_soyad'] ?? '');
    $rol      = $_POST['rol'] ?? 'garson';
    $pin_kodu = trim($_POST['pin_kodu'] ?? '');

    if ($ad_soyad !== '' && $pin_kodu !== '' && in_array($rol, ['admin', 'garson'])) {
        $chk = $db->prepare("SELECT id FROM personeller WHERE pin_kodu = ?");
        $chk->execute([$pin_kodu]);
        if ($chk->fetch()) {
            $mesaj = "Bu PIN kodu başka bir personel tarafından kullanılıyor. Farklı bir PIN belirleyin.";
            $mesaj_tip = "danger";
        } else {
            $ins = $db->prepare("INSERT INTO personeller (ad_soyad, rol, pin_kodu, aktif) VALUES (?, ?, ?, 1)");
            $ins->execute([$ad_soyad, $rol, $pin_kodu]);
            $mesaj = htmlspecialchars($ad_soyad) . " sisteme başarıyla eklendi.";
        }
    } else {
        $mesaj = "Lütfen tüm alanları eksiksiz doldurun.";
        $mesaj_tip = "danger";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rol_degistir'])) {
    $hedef_id = intval($_POST['personel_id'] ?? 0);
    $yeni_rol = $_POST['yeni_rol'] ?? '';

    if ($hedef_id > 0 && in_array($yeni_rol, ['admin', 'garson'])) {
        $h_stmt = $db->prepare("SELECT * FROM personeller WHERE id = ?");
        $h_stmt->execute([$hedef_id]);
        $hedef = $h_stmt->fetch(PDO::FETCH_ASSOC);

        if ($hedef) {
            if ($hedef['rol'] === 'admin' && $yeni_rol !== 'admin' && aktifAdminSayisi($db) <= 1) {
                $mesaj = "Sistemde en az 1 aktif Yönetici (Admin) bulunmalıdır!";
                $mesaj_tip = "danger";
            } else {
                $db->prepare("UPDATE personeller SET rol = ? WHERE id = ?")->execute([$yeni_rol, $hedef_id]);
                $mesaj = htmlspecialchars($hedef['ad_soyad']) . " adlı personelin yetki rolü güncellendi.";
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pin_guncelle'])) {
    $hedef_id = intval($_POST['personel_id'] ?? 0);
    $yeni_pin = trim($_POST['yeni_pin'] ?? '');

    if ($hedef_id > 0 && $yeni_pin !== '') {
        $chk = $db->prepare("SELECT id FROM personeller WHERE pin_kodu = ? AND id != ?");
        $chk->execute([$yeni_pin, $hedef_id]);
        if ($chk->fetch()) {
            $mesaj = "Bu PIN kodu başka bir personele tanımlı.";
            $mesaj_tip = "danger";
        } else {
            $db->prepare("UPDATE personeller SET pin_kodu = ? WHERE id = ?")->execute([$yeni_pin, $hedef_id]);
            $mesaj = "Personel PIN kodu güncellendi.";
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['durum_degistir'])) {
    $hedef_id = intval($_POST['personel_id'] ?? 0);
    if ($hedef_id === intval($aktif_personel['id'])) {
        $mesaj = "Kendi aktif oturumunuzu pasife alamazsınız.";
        $mesaj_tip = "danger";
    } else {
        $h_stmt = $db->prepare("SELECT * FROM personeller WHERE id = ?");
        $h_stmt->execute([$hedef_id]);
        $hedef = $h_stmt->fetch(PDO::FETCH_ASSOC);
        if ($hedef) {
            $yeni_durum = $hedef['aktif'] ? 0 : 1;
            if ($hedef['rol'] === 'admin' && $yeni_durum === 0 && aktifAdminSayisi($db) <= 1) {
                $mesaj = "Son aktif yönetici hesabı pasife alınamaz.";
                $mesaj_tip = "danger";
            } else {
                $db->prepare("UPDATE personeller SET aktif = ? WHERE id = ?")->execute([$yeni_durum, $hedef_id]);
                $mesaj = htmlspecialchars($hedef['ad_soyad']) . ($yeni_durum ? " aktif edildi." : " pasife alındı.");
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['personel_sil'])) {
    $hedef_id = intval($_POST['personel_id'] ?? 0);
    if ($hedef_id === intval($aktif_personel['id'])) {
        $mesaj = "Kendi hesabınızı silemezsiniz.";
        $mesaj_tip = "danger";
    } else {
        $h_stmt = $db->prepare("SELECT * FROM personeller WHERE id = ?");
        $h_stmt->execute([$hedef_id]);
        $hedef = $h_stmt->fetch(PDO::FETCH_ASSOC);
        if ($hedef) {
            if ($hedef['rol'] === 'admin' && $hedef['aktif'] == 1 && aktifAdminSayisi($db) <= 1) {
                $mesaj = "Son aktif yönetici silinemez.";
                $mesaj_tip = "danger";
            } else {
                $db->prepare("DELETE FROM personeller WHERE id = ?")->execute([$hedef_id]);
                $mesaj = htmlspecialchars($hedef['ad_soyad']) . " sistemden silindi.";
            }
        }
    }
}

$personeller = $db->query("SELECT * FROM personeller WHERE rol IN ('admin', 'garson') ORDER BY FIELD(rol, 'admin', 'garson'), id ASC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RestoPlus | Personel & Yetki Yönetimi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .role-matrix-card {
            background: #ffffff;
            border-radius: 22px;
            border: 1px solid rgba(229, 231, 235, 0.95);
            box-shadow: 0 6px 22px rgba(17, 24, 39, 0.04);
            padding: 22px 24px;
            height: 100%;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .role-matrix-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 26px rgba(17, 24, 39, 0.07);
        }
        .role-icon-box {
            width: 44px;
            height: 44px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            flex-shrink: 0;
        }
        .perm-item {
            font-size: 0.84rem;
            padding: 6px 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .staff-avatar {
            width: 38px;
            height: 38px;
            border-radius: 12px;
            font-weight: 800;
            font-size: 0.9rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .pin-pill {
            font-family: monospace;
            background: #f3f4f6;
            border: 1px solid #e5e7eb;
            padding: 5px 12px;
            border-radius: 10px;
            font-weight: 800;
            letter-spacing: 2px;
            cursor: pointer;
            user-select: none;
            transition: all 0.15s;
        }
        .pin-pill:hover {
            border-color: #f97316;
            background: #fff7ed;
        }
        .modern-input {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 13px;
            padding: 10px 14px;
            font-size: 0.88rem;
            transition: all 0.2s;
        }
        .modern-input:focus {
            background-color: #ffffff;
            border-color: #f97316;
            box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.15);
        }
    </style>
</head>
<body>

<?php personelNavbarGetir('personeller.php', 'Personel & Yetki', 'PERSONEL & YETKİ KONTROLÜ'); ?>

<div class="container pb-5" style="max-width: 1280px; padding: 0 20px;">

    <?php if ($mesaj !== ''): ?>
        <div class="alert alert-<?php echo $mesaj_tip; ?> border-0 rounded-4 shadow-sm fw-bold small mb-4">
            <i class="fa-solid <?php echo ($mesaj_tip === 'success') ? 'fa-circle-check' : 'fa-circle-exclamation'; ?> me-2"></i>
            <?php echo $mesaj; ?>
        </div>
    <?php endif; ?>

    <div class="row g-4 mb-4">
        <div class="col-md-6">
            <div class="role-matrix-card" style="border-top: 4px solid #f97316;">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="role-icon-box" style="background: #fff7ed; color: #ea580c;">
                            <i class="fa-solid fa-shield-halved"></i>
                        </div>
                        <div style="line-height: 1.25;">
                            <h6 class="fw-extrabold text-dark mb-0">Yönetici (Admin)</h6>
                            <small class="text-muted">Tüm sistem ve finans yetkisi</small>
                        </div>
                    </div>
                    <span class="badge rounded-pill px-3 py-2 fw-bold" style="background:#fff7ed; color:#ea580c; border:1px solid #fed7aa;">Tam Erişim</span>
                </div>
                <div class="perm-item text-dark fw-semibold"><i class="fa-solid fa-circle-check text-success"></i> Menü, Fiyat & Stok Yönetimi</div>
                <div class="perm-item text-dark fw-semibold"><i class="fa-solid fa-circle-check text-success"></i> Restoran Cirosu & Bağış Havuzu Raporları</div>
                <div class="perm-item text-dark fw-semibold"><i class="fa-solid fa-circle-check text-success"></i> Personel Ekleme, Rol & PIN Yönetimi</div>
                <div class="perm-item text-dark fw-semibold"><i class="fa-solid fa-circle-check text-success"></i> Masalar, Kasa Nakit & Mutfak Ekranı</div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="role-matrix-card" style="border-top: 4px solid #10b981;">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="role-icon-box" style="background: #ecfdf5; color: #059669;">
                            <i class="fa-solid fa-bell-concierge"></i>
                        </div>
                        <div style="line-height: 1.25;">
                            <h6 class="fw-extrabold text-dark mb-0">Garson</h6>
                            <small class="text-muted">Salon, kasa ve mutfak operasyonu</small>
                        </div>
                    </div>
                    <span class="badge rounded-pill px-3 py-2 fw-bold" style="background:#ecfdf5; color:#059669; border:1px solid #a7f3d0;">Operasyon Yetkisi</span>
                </div>
                <div class="perm-item text-dark fw-semibold"><i class="fa-solid fa-circle-check text-success"></i> Masalar & Manuel Masa Boşaltma</div>
                <div class="perm-item text-dark fw-semibold"><i class="fa-solid fa-circle-check text-success"></i> Kasadan Nakit Sipariş Açma</div>
                <div class="perm-item text-dark fw-semibold"><i class="fa-solid fa-circle-check text-success"></i> Mutfak Ekranı (Sipariş Hazırlama & Servis)</div>
                <div class="perm-item text-muted"><i class="fa-solid fa-circle-xmark text-danger"></i> Ciro Raporları, Menü & Personel Ayarları Kapalı</div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="rp-surface-card p-4">
                <div class="d-flex align-items-center gap-3 mb-3 pb-2 border-bottom">
                    <span class="role-icon-box" style="width:36px; height:36px; border-radius:10px; background:#fff7ed; color:#f97316; font-size:0.95rem;">
                        <i class="fa-solid fa-user-plus"></i>
                    </span>
                    <h6 class="fw-extrabold text-dark mb-0">Yeni Personel Tanımla</h6>
                </div>

                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Ad Soyad</label>
                        <input type="text" name="ad_soyad" class="form-control modern-input" placeholder="Örn: Ahmet Yılmaz" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Yetki Rolü</label>
                        <select name="rol" class="form-select modern-input fw-semibold">
                            <option value="garson">🟢 Garson (Masalar, Kasa & Mutfak)</option>
                            <option value="admin">🟠 Yönetici / Admin (Tam Yetki)</option>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-bold text-muted">Giriş PIN Kodu (4-6 Hane)</label>
                        <input type="text" name="pin_kodu" maxlength="6" pattern="[0-9]{4,6}" class="form-control modern-input font-monospace fw-bold" placeholder="Örn: 4545" required>
                        <small class="text-muted d-block mt-1" style="font-size: 0.72rem;">Sadece rakamlardan oluşan benzersiz 4-6 haneli şifre.</small>
                    </div>
                    <button type="submit" name="personel_ekle" class="rp-primary-btn w-100">
                        <i class="fa-solid fa-plus"></i>
                        <span>Personeli Kaydet</span>
                    </button>
                </form>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="rp-surface-card p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
                    <div class="d-flex align-items-center gap-3">
                        <span class="role-icon-box" style="width:36px; height:36px; border-radius:10px; background:#11151f; color:#f97316; font-size:0.95rem;">
                            <i class="fa-solid fa-users-gear"></i>
                        </span>
                        <h6 class="fw-extrabold text-dark mb-0">Kayıtlı Personeller (<?php echo count($personeller); ?>)</h6>
                    </div>
                    <span class="badge bg-light text-muted border rounded-pill px-3 py-2" style="font-size:0.74rem;">
                        <i class="fa-regular fa-eye me-1"></i> PIN üzerine tıklayarak gizle/göster
                    </span>
                </div>

                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr class="small text-muted border-bottom">
                                <th>Personel</th>
                                <th>Yetki Rolü</th>
                                <th>PIN</th>
                                <th>Son Giriş</th>
                                <th>Durum</th>
                                <th class="text-end">İşlemler</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($personeller as $p): 
                                $is_self = $p['id'] == $aktif_personel['id'];
                                $initial = mb_strtoupper(mb_substr(trim($p['ad_soyad']), 0, 1, 'UTF-8'), 'UTF-8');
                                $avatar_bg = ($p['rol'] === 'admin') ? 'background:#fff7ed; color:#ea580c; border:1px solid #fed7aa;' : 'background:#ecfdf5; color:#059669; border:1px solid #a7f3d0;';
                            ?>
                                <tr class="<?php echo $p['aktif'] ? '' : 'opacity-50'; ?>">
                                    <td>
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="staff-avatar" style="<?php echo $avatar_bg; ?>"><?php echo htmlspecialchars($initial); ?></div>
                                            <div style="line-height: 1.25;">
                                                <div class="fw-bold text-dark small">
                                                    <?php echo htmlspecialchars($p['ad_soyad']); ?>
                                                    <?php if ($is_self): ?>
                                                        <span class="badge bg-dark rounded-pill ms-1" style="font-size:0.62rem;">SİZ</span>
                                                    <?php endif; ?>
                                                </div>
                                                <small class="text-muted" style="font-size:0.72rem;">ID #<?php echo $p['id']; ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="personel_id" value="<?php echo $p['id']; ?>">
                                            <input type="hidden" name="rol_degistir" value="1">
                                            <select name="yeni_rol" onchange="this.form.submit()" class="form-select form-select-sm fw-bold border rounded-pill px-3" style="width: 145px; font-size: 0.78rem; background-color:#f8fafc;">
                                                <option value="admin"  <?php echo ($p['rol'] === 'admin')  ? 'selected' : ''; ?>>🟠 Admin</option>
                                                <option value="garson" <?php echo ($p['rol'] === 'garson') ? 'selected' : ''; ?>>🟢 Garson</option>
                                            </select>
                                        </form>
                                    </td>
                                    <td>
                                        <span class="pin-pill small" data-pin="<?php echo htmlspecialchars($p['pin_kodu']); ?>" onclick="togglePin(this)">••••</span>
                                    </td>
                                    <td>
                                        <small class="text-muted fw-semibold" style="font-size: 0.76rem;">
                                            <i class="fa-regular fa-clock me-1 opacity-75"></i>
                                            <?php echo $p['son_giris'] ? date('d.m H:i', strtotime($p['son_giris'])) : 'Henüz yok'; ?>
                                        </small>
                                    </td>
                                    <td>
                                        <?php if ($p['aktif']): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-1">● Aktif</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary border rounded-pill px-3 py-1">Pasif</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <button type="button" class="btn btn-sm btn-light border rounded-3" title="PIN Değiştir"
                                                    onclick="openPinModal(<?php echo $p['id']; ?>, '<?php echo htmlspecialchars($p['ad_soyad'], ENT_QUOTES); ?>')">
                                                <i class="fa-solid fa-key text-warning"></i>
                                            </button>

                                            <?php if (!$is_self): ?>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="personel_id" value="<?php echo $p['id']; ?>">
                                                    <button type="submit" name="durum_degistir" class="btn btn-sm btn-light border rounded-3" title="<?php echo $p['aktif'] ? 'Pasife Al' : 'Aktifleştir'; ?>">
                                                        <i class="fa-solid <?php echo $p['aktif'] ? 'fa-user-slash text-secondary' : 'fa-user-check text-success'; ?>"></i>
                                                    </button>
                                                </form>

                                                <form method="POST" class="d-inline" onsubmit="return confirm('Bu personeli silmek istediğinize emin misiniz?');">
                                                    <input type="hidden" name="personel_id" value="<?php echo $p['id']; ?>">
                                                    <button type="submit" name="personel_sil" class="btn btn-sm btn-light border rounded-3" title="Sil">
                                                        <i class="fa-solid fa-trash text-danger"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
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

<div class="modal fade" id="pinModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content rounded-4 border-0 shadow-lg p-2">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-key text-warning me-2"></i>PIN Güncelle</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2" id="pinModalPersonelAd"></p>
                <form method="POST">
                    <input type="hidden" name="personel_id" id="pinModalPersonelId">
                    <input type="text" name="yeni_pin" maxlength="6" pattern="[0-9]{4,6}" class="form-control text-center font-monospace fw-bold fs-5 modern-input mb-3" placeholder="Yeni PIN" required>
                    <button type="submit" name="pin_guncelle" class="btn btn-dark w-100 fw-bold rounded-pill py-2">Kaydet</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function togglePin(el) {
    const realPin = el.getAttribute('data-pin');
    el.innerText = (el.innerText === '••••') ? realPin : '••••';
}
function openPinModal(id, ad) {
    document.getElementById('pinModalPersonelId').value = id;
    document.getElementById('pinModalPersonelAd').innerText = ad + ' için yeni PIN belirleyin:';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('pinModal')).show();
}
</script>
</body>
</html>