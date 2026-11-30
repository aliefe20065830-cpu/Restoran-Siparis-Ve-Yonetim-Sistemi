<?php
require_once 'db.php';
require_once 'auth.php';

if (!empty($_SESSION['personel_logged_in']) && !isset($_GET['yetki_hata'])) {
    $hedef = (($_SESSION['personel_rol'] ?? '') === 'admin') ? 'admin.php' : 'masalar.php';
    header("Location: " . $hedef);
    exit;
}

$hata_mesaji = '';
$bilgi_mesaji = '';
$kalan_kilit = girisKilitKontrol();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['personel_giris'])) {
    if (!csrfDogrula($_POST['csrf_token'] ?? '')) {
        $hata_mesaji = "Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.";
    } elseif ($kalan_kilit > 0) {
        $hata_mesaji = "Çok fazla hatalı deneme yaptınız. Lütfen " . $kalan_kilit . " saniye sonra tekrar deneyin.";
    } else {
        $girilen_pin = $_POST['pin_kodu'] ?? '';
        if (!personelGirisIsle($db, $girilen_pin)) {
            $kalan_kilit = girisKilitKontrol();
            $hata_mesaji = ($kalan_kilit > 0)
                ? "5 kez hatalı PIN girildi. Giriş 3 dakika kilitlendi."
                : "Hatalı veya pasif personel PIN kodu girdiniz.";
        }
    }
}

if (isset($_GET['yetki_hata'])) {
    $bilgi_mesaji = ($_GET['yetki_hata'] === 'pasif')
        ? "Personel hesabınız pasif durumda."
        : "Yönetim ekranlarına erişmek için lütfen PIN kodunuzla giriş yapın.";
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RestoPlus | Personel & Yönetici Girişi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: radial-gradient(circle at top right, #292524 0%, #1c1917 65%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .login-card {
            background: #ffffff;
            border-radius: 24px;
            width: 100%;
            max-width: 390px;
            padding: 32px 28px;
            box-shadow: 0 24px 48px rgba(0, 0, 0, 0.35);
        }
        .brand-badge {
            width: 52px;
            height: 52px;
            border-radius: 16px;
            background: linear-gradient(135deg, #f97316, #ea580c);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 14px auto;
            font-size: 1.3rem;
            box-shadow: 0 10px 20px rgba(249, 115, 22, 0.3);
        }
        .pin-input {
            letter-spacing: 0.35em;
            font-size: 1.35rem;
            font-weight: 800;
            text-align: center;
            background: #fafaf9;
            border: 1.5px solid #e7e5e4;
            border-radius: 14px;
            padding: 12px;
        }
        .pin-input:focus {
            border-color: #f97316;
            box-shadow: 0 0 0 4px rgba(249, 115, 22, 0.14);
            background: #ffffff;
        }
        .btn-login {
            background: linear-gradient(135deg, #f97316, #ea580c);
            color: #ffffff;
            border: none;
            border-radius: 14px;
            font-weight: 700;
            padding: 12px;
            width: 100%;
        }
        .btn-login:hover {
            background: linear-gradient(135deg, #ea580c, #c2410c);
            color: #ffffff;
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="brand-badge">
            <i class="fa-solid fa-shield-halved"></i>
        </div>
        <h5 class="text-center fw-bold mb-1" style="color: #1c1917;">Resto<span style="color: #f97316;">Plus</span> Yönetim</h5>
        <p class="text-center text-muted small mb-4">Personel veya Yönetici PIN Kodunuzu Girin</p>

        <?php if ($hata_mesaji !== ''): ?>
            <div class="alert alert-danger border-0 rounded-3 small fw-semibold py-2 mb-3">
                <i class="fa-solid fa-circle-exclamation me-1"></i><?php echo htmlspecialchars($hata_mesaji); ?>
            </div>
        <?php endif; ?>

        <?php if ($bilgi_mesaji !== ''): ?>
            <div class="alert alert-warning border-0 rounded-3 small fw-semibold py-2 mb-3">
                <i class="fa-solid fa-circle-info me-1"></i><?php echo htmlspecialchars($bilgi_mesaji); ?>
            </div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfTokenGetir()); ?>">
            <div class="mb-3">
                <input type="password" name="pin_kodu" inputmode="numeric" maxlength="10" class="form-control pin-input" placeholder="••••" autofocus required <?php echo ($kalan_kilit > 0) ? 'disabled' : ''; ?>>
            </div>
            <button type="submit" name="personel_giris" class="btn btn-login" <?php echo ($kalan_kilit > 0) ? 'disabled' : ''; ?>>
                <i class="fa-solid fa-right-to-bracket me-2"></i>Panele Giriş Yap
            </button>
        </form>
    </div>
</body>
</html>