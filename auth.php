<?php
if (!headers_sent()) {
    header("X-Frame-Options: SAMEORIGIN");
    header("X-Content-Type-Options: nosniff");
    header("Referrer-Policy: strict-origin-when-cross-origin");
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

// =========================================================================
// GERİ DÖNÜŞ ANAHTARI:
// Beğenmezsen burayı false yap -> Anında eski tek şifreli (1234) sisteme döner.
// =========================================================================
$ROL_SISTEMI_AKTIF = true;

if (isset($_GET['cikis'])) {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params["path"], $params["domain"], $params["secure"], $params["httponly"]);
    }
    session_destroy();
    header("Location: personel_giris.php");
    exit;
}

function csrfTokenGetir() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfDogrula($token) {
    return !empty($_SESSION['csrf_token']) && is_string($token) && hash_equals($_SESSION['csrf_token'], $token);
}

function girisKilitKontrol() {
    $kilit_bitis = intval($_SESSION['pin_kilit_bitis'] ?? 0);
    if ($kilit_bitis > time()) {
        return $kilit_bitis - time();
    }
    if ($kilit_bitis > 0) {
        unset($_SESSION['pin_kilit_bitis'], $_SESSION['pin_deneme_sayisi']);
    }
    return 0;
}

function hataliPinKaydet() {
    $deneme = intval($_SESSION['pin_deneme_sayisi'] ?? 0) + 1;
    $_SESSION['pin_deneme_sayisi'] = $deneme;
    if ($deneme >= 5) {
        $_SESSION['pin_kilit_bitis'] = time() + 180; // 5 hatalı denemede 3 dakika kilit
    }
}

function personelGirisIsle($db, $girilen_pin) {
    global $ROL_SISTEMI_AKTIF;

    if (girisKilitKontrol() > 0) {
        return false;
    }

    $girilen_pin = trim((string)$girilen_pin);
    if ($girilen_pin === '' || strlen($girilen_pin) > 20) {
        hataliPinKaydet();
        return false;
    }

    if (!$ROL_SISTEMI_AKTIF) {
        if (hash_equals('1234', $girilen_pin)) {
            unset($_SESSION['pin_deneme_sayisi'], $_SESSION['pin_kilit_bitis']);
            session_regenerate_id(true);
            $_SESSION['personel_logged_in'] = true;
            $_SESSION['personel_ad'] = 'Yönetici';
            $_SESSION['personel_rol'] = 'admin';
            header("Location: mutfak.php");
            exit;
        }
        hataliPinKaydet();
        return false;
    }

    $p_stmt = $db->prepare("SELECT * FROM personeller WHERE pin_kodu = ? AND aktif = 1 LIMIT 1");
    $p_stmt->execute([$girilen_pin]);
    $personel = $p_stmt->fetch(PDO::FETCH_ASSOC);

    if ($personel) {
        unset($_SESSION['pin_deneme_sayisi'], $_SESSION['pin_kilit_bitis']);
        session_regenerate_id(true);

        $_SESSION['personel_logged_in'] = true;
        $_SESSION['personel_id'] = $personel['id'];
        $_SESSION['personel_ad'] = $personel['ad_soyad'];
        $_SESSION['personel_rol'] = $personel['rol'];

        $db->prepare("UPDATE personeller SET son_giris = NOW() WHERE id = ?")->execute([$personel['id']]);

        if ($personel['rol'] === 'admin') {
            header("Location: admin.php");
        } else {
            header("Location: masalar.php");
        }
        exit;
    }

    hataliPinKaydet();
    return false;
}

function yetkiKontrol(array $izinli_roller = []) {
    global $db, $ROL_SISTEMI_AKTIF;

    if (!$ROL_SISTEMI_AKTIF) {
        if (empty($_SESSION['personel_logged_in'])) {
            header("Location: personel_giris.php");
            exit;
        }
        return ['id' => 0, 'ad_soyad' => 'Yönetici', 'rol' => 'admin'];
    }

    if (empty($_SESSION['personel_id'])) {
        header("Location: personel_giris.php?yetki_hata=oturum");
        exit;
    }

    $stmt = $db->prepare("SELECT * FROM personeller WHERE id = ? AND aktif = 1 LIMIT 1");
    $stmt->execute([intval($_SESSION['personel_id'])]);
    $personel = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$personel) {
        $_SESSION = [];
        session_destroy();
        header("Location: personel_giris.php?yetki_hata=pasif");
        exit;
    }

    $_SESSION['personel_logged_in'] = true;
    $_SESSION['personel_ad'] = $personel['ad_soyad'];
    $_SESSION['personel_rol'] = $personel['rol'];

    if (!empty($izinli_roller) && !in_array($personel['rol'], $izinli_roller)) {
        header("Location: masalar.php?yetkisiz=1");
        exit;
    }

    return $personel;
}

function rolBilgiGetir($rol) {
    $roller = [
        'admin'  => ['ad' => 'Yönetici (Admin)', 'renk' => '#fb923c', 'bg' => 'rgba(249,115,22,0.18)', 'border' => 'rgba(249,115,22,0.35)', 'ikon' => 'fa-shield-halved'],
        'garson' => ['ad' => 'Garson',           'renk' => '#34d399', 'bg' => 'rgba(16,185,129,0.18)', 'border' => 'rgba(16,185,129,0.35)', 'ikon' => 'fa-bell-concierge']
    ];
    return $roller[$rol] ?? $roller['garson'];
}

function personelNavbarGetir($aktif_sayfa = '', $sayfa_baslik = '', $sayfa_alt = '') {
    global $ROL_SISTEMI_AKTIF;

    $rol = $ROL_SISTEMI_AKTIF ? ($_SESSION['personel_rol'] ?? 'garson') : 'admin';
    $ad  = $ROL_SISTEMI_AKTIF ? ($_SESSION['personel_ad'] ?? 'Personel') : 'Yönetici';
    $bilgi = rolBilgiGetir($rol);
    $bas_harf = mb_strtoupper(mb_substr(trim($ad), 0, 1, 'UTF-8'), 'UTF-8');

    $menuler = [
        ['dosya' => 'masalar.php',     'baslik' => 'Masalar & Kasa',     'ikon' => 'fa-table-cells-large', 'roller' => ['admin', 'garson']],
        ['dosya' => 'mutfak.php',      'baslik' => 'Mutfak Ekranı',      'ikon' => 'fa-fire-burner',       'roller' => ['admin', 'garson']],
        ['dosya' => 'admin.php',       'baslik' => 'Menü, Stok & Rapor', 'ikon' => 'fa-chart-pie',         'roller' => ['admin']],
    ];

    if ($ROL_SISTEMI_AKTIF) {
        $menuler[] = ['dosya' => 'personeller.php', 'baslik' => 'Personel & Yetki', 'ikon' => 'fa-users-gear', 'roller' => ['admin']];
    }
    $qr_aktif = ($aktif_sayfa === 'Qr.php');
    ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --rp-dark: #11151f;
            --rp-dark-2: #1c2232;
            --rp-accent: #f97316;
            --rp-accent-hover: #ea580c;
            --rp-accent-soft: #fff7ed;
            --rp-accent-border: #fed7aa;
            --rp-bg: #f6f7f9;
            --rp-card: #ffffff;
            --rp-text: #111827;
            --rp-muted: #6b7280;
            --rp-border: #e5e7eb;
            --rp-green: #10b981;
        }
        body, button, input, select, textarea {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }
        body {
            background-color: var(--rp-bg);
            color: var(--rp-text);
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            letter-spacing: -0.01em;
            font-variant-numeric: tabular-nums;
        }
        .fw-extrabold { font-weight: 800 !important; }
        .fw-semibold { font-weight: 600 !important; }

        .rp-admin-hero {
            background: radial-gradient(circle at 90% 10%, rgba(249, 115, 22, 0.22) 0%, transparent 45%),
                        linear-gradient(145deg, var(--rp-dark) 0%, var(--rp-dark-2) 100%);
            color: #ffffff;
            border-radius: 0 0 26px 26px;
            padding: 18px 0 22px 0;
            box-shadow: 0 12px 30px rgba(17, 21, 31, 0.14);
            margin-bottom: 24px;
        }
        .rp-brand {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            color: #ffffff;
        }
        .rp-logo-box {
            width: 42px;
            height: 42px;
            border-radius: 13px;
            background: linear-gradient(135deg, #f97316, #ea580c);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 18px rgba(249, 115, 22, 0.35);
            flex-shrink: 0;
        }
        .rp-brand-name {
            font-weight: 800;
            font-size: 1.32rem;
            letter-spacing: -0.03em;
            line-height: 1.15;
        }
        .rp-brand-name span { color: var(--rp-accent); }
        .rp-brand-sub {
            font-size: 0.68rem;
            color: #9ca3af;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            margin-top: 2px;
        }
        .rp-nav-pills {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            margin-top: 16px;
            padding-top: 14px;
            border-top: 1px solid rgba(255, 255, 255, 0.09);
        }
        .rp-nav-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 9px 18px;
            border-radius: 50px;
            font-size: 0.84rem;
            font-weight: 700;
            line-height: 1.2;
            text-decoration: none;
            color: #d1d5db;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.1);
            transition: all 0.2s ease;
        }
        .rp-nav-pill:hover {
            background: rgba(255, 255, 255, 0.13);
            color: #ffffff;
            transform: translateY(-1px);
        }
        .rp-nav-pill.active {
            background: linear-gradient(135deg, #f97316, #ea580c);
            color: #ffffff;
            border-color: transparent;
            box-shadow: 0 6px 16px rgba(249, 115, 22, 0.35);
        }
        .rp-user-chip {
            background: rgba(255, 255, 255, 0.08);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.14);
            border-radius: 50px;
            padding: 5px 14px 5px 6px;
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }
        .rp-user-avatar {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: linear-gradient(135deg, #f97316, #ea580c);
            color: #ffffff;
            font-weight: 800;
            font-size: 0.88rem;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .rp-qr-btn {
            height: 40px;
            padding: 0 15px;
            border-radius: 50px;
            background: <?php echo $qr_aktif ? 'linear-gradient(135deg, #f97316, #ea580c)' : 'rgba(255, 255, 255, 0.09)'; ?>;
            border: 1px solid <?php echo $qr_aktif ? 'transparent' : 'rgba(255, 255, 255, 0.16)'; ?>;
            color: #ffffff;
            font-size: 0.82rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            text-decoration: none;
            transition: all 0.2s ease;
            box-shadow: <?php echo $qr_aktif ? '0 6px 16px rgba(249, 115, 22, 0.35)' : 'none'; ?>;
        }
        .rp-qr-btn:hover {
            background: rgba(249, 115, 22, 0.28);
            border-color: var(--rp-accent);
            color: #ffffff;
        }
        .rp-logout-btn {
            height: 40px;
            background: rgba(239, 68, 68, 0.16);
            border: 1px solid rgba(239, 68, 68, 0.35);
            color: #fca5a5;
            border-radius: 50px;
            padding: 0 16px;
            font-size: 0.82rem;
            font-weight: 700;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            transition: all 0.2s ease;
        }
        .rp-logout-btn:hover {
            background: #ef4444;
            color: #ffffff;
            border-color: #ef4444;
        }
        .rp-surface-card {
            background: var(--rp-card);
            border-radius: 22px;
            border: 1px solid rgba(229, 231, 235, 0.95);
            box-shadow: 0 6px 22px rgba(17, 24, 39, 0.04);
        }
        .rp-primary-btn {
            background: linear-gradient(135deg, #f97316, #ea580c);
            color: #ffffff;
            border: none;
            border-radius: 14px;
            padding: 11px 18px;
            font-weight: 800;
            font-size: 0.88rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow: 0 6px 16px rgba(249, 115, 22, 0.26);
            transition: all 0.2s ease;
        }
        .rp-primary-btn:hover {
            transform: translateY(-1px);
            background: linear-gradient(135deg, #ea580c, #c2410c);
            color: #ffffff;
        }
        .live-dot-sm {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background-color: #10b981;
            box-shadow: 0 0 8px #10b981;
            display: inline-block;
            flex-shrink: 0;
        }
        @media print {
            .rp-admin-hero, .no-print { display: none !important; }
            body { background: #ffffff !important; }
        }
    </style>

    <header class="rp-admin-hero">
        <div class="container" style="max-width: 1280px; padding: 0 20px;">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <a href="masalar.php" class="rp-brand">
                    <div class="rp-logo-box">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M4 15C4 10.5817 7.58172 7 12 7C16.4183 7 20 10.5817 20 15H4Z" fill="white"/>
                            <rect x="2.5" y="16.8" width="19" height="2.2" rx="1.1" fill="white"/>
                            <circle cx="12" cy="4.5" r="1.5" fill="white"/>
                            <circle cx="18.5" cy="6" r="4.2" fill="#11151F"/>
                            <path d="M18.5 4.2V7.8M16.7 6H20.3" stroke="#10B981" stroke-width="1.8" stroke-linecap="round"/>
                        </svg>
                    </div>
                    <div>
                        <div class="rp-brand-name">Resto<span>Plus</span></div>
                        <div class="rp-brand-sub"><?php echo $sayfa_alt !== '' ? htmlspecialchars($sayfa_alt) : 'RESTORAN YÖNETİM PANELİ'; ?></div>
                    </div>
                </a>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="rp-user-chip">
                        <div class="rp-user-avatar"><?php echo htmlspecialchars($bas_harf); ?></div>
                        <div style="line-height: 1.2;">
                            <div class="text-white fw-bold" style="font-size: 0.84rem;"><?php echo htmlspecialchars($ad); ?></div>
                            <span class="badge rounded-pill mt-1" style="background: <?php echo $bilgi['bg']; ?>; color: <?php echo $bilgi['renk']; ?>; border: 1px solid <?php echo $bilgi['border']; ?>; font-size: 0.65rem; font-weight: 700;">
                                <i class="fa-solid <?php echo $bilgi['ikon']; ?> me-1"></i><?php echo $bilgi['ad']; ?>
                            </span>
                        </div>
                    </div>

                    <a href="Qr.php" class="rp-qr-btn" title="Tüm Masa QR Kodlarını Görüntüle & Yazdır">
                        <i class="fa-solid fa-qrcode text-warning"></i>
                        <span>Masa QR Kodları</span>
                    </a>

                    <a href="?cikis=1" class="rp-logout-btn" title="Güvenli Çıkış">
                        <i class="fa-solid fa-right-from-bracket"></i>
                        <span class="d-none d-sm-inline">Çıkış</span>
                    </a>
                </div>
            </div>

            <nav class="rp-nav-pills">
                <?php foreach ($menuler as $m): ?>
                    <?php if (in_array($rol, $m['roller'])): $is_active = ($aktif_sayfa === $m['dosya']); ?>
                        <a href="<?php echo $m['dosya']; ?>" class="rp-nav-pill <?php echo $is_active ? 'active' : ''; ?>">
                            <i class="fa-solid <?php echo $m['ikon']; ?>"></i>
                            <span><?php echo $m['baslik']; ?></span>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </nav>
        </div>
    </header>

    <?php if (isset($_GET['yetkisiz'])): ?>
        <div class="container mb-3" style="max-width: 1280px; padding: 0 20px;">
            <div class="alert alert-danger border-0 rounded-4 shadow-sm d-flex align-items-center gap-2 fw-bold small">
                <i class="fa-solid fa-triangle-exclamation fs-5"></i>
                <span>Bu sayfaya erişim yetkiniz bulunmuyor. Yetkili olduğunuz ekrana yönlendirildiniz.</span>
            </div>
        </div>
    <?php endif;
}