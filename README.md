# RestoPlus — Restoran Sipariş, QR Menü ve Stok Takip Sistemi

PHP ve MySQL tabanlı; müşterilerin masa üzerindeki QR kodu okutarak sipariş verebildiği, ödemelerin kart ve peşin alındığı ve sipariş anında stokların otomatik güncellendiği web tabanlı restoran otomasyon sistemidir.

## Temel Özellikler

* **Müşteri QR Menü & Peşin Ödeme (`siparis.php`):** Masaya özel QR kod ile menüye erişim, ürün özelleştirme seçenekleri, sepet içi tamamlayıcı ürün önerileri, gönüllü hesap yuvarlama (bağış havuzu) ve kartla ödeme ekranı.
* **Masa Yönetimi & Kasa Siparişi (`masalar.php`):** Dolu/müsait masa takibi, garson/kasa üzerinden nakit sipariş oluşturma ve müşteri ayrıldığında masa durumunu manuel sıfırlama.
* **Canlı Mutfak Ekranı (`mutfak.php`):** Gelen siparişlerin anlık takibi ve hazırlık durumu yönetimi.
* **Yönetim Paneli (`admin.php`, `urunler.php`):** Kategori ve ürün ekleme/düzenleme, stok takibi, satış ve bağış havuzu raporları.
* **Rol Tabanlı Yetkilendirme (`personel_giris.php`, `personeller.php`, `auth.php`):** Yönetici (Admin) ve Garson rolleri için PIN tabanlı giriş ve erişim kontrolü.
* **Otomatik Fiş ve QR Kod Üretici (`fis.php`, `Qr.php`):** Sipariş sonrası dijital fiş dökümü ve masalara özel yazdırılabilir QR kod çıktıları.

## Kullanılan Teknolojiler

* **Backend:** PHP 8+ (PDO)
* **Veritabanı:** MySQL (`rrestoran_db`)
* **Frontend:** HTML5, CSS3, JavaScript, Bootstrap 5, Font Awesome
* **Yerel Sunucu Ortamı:** WampServer

## Kurulum (WampServer)

1. Proje dosyalarını `C:\wamp64\www\RRestoran` dizinine yerleştirin.
2. `http://localhost/phpmyadmin` üzerinden `rrestoran_db` adında yeni bir veritabanı oluşturun ve proje içindeki `rrestoran_db.sql` dosyasını içe aktarın (Import).
3. Veritabanı bağlantı ayarlarınızı `db.php` dosyası üzerinden kontrol edin.
4. Tarayıcıdan uygulamayı başlatın:
   * **Müşteri Menüsü:** `http://localhost/RRestoran/siparis.php?masa_id=1`
   * **Personel / Yönetici Girişi:** `http://localhost/RRestoran/personel_giris.php`

## Varsayılan Test PIN Kodları

* **Yönetici (Admin):** `1111`
* **Garson:** `2222`

---
**Geliştirici:** Ali Efe Şahin
