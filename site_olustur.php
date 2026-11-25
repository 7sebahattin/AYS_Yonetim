<?php
// ============================================================
//  site_olustur.php — MEVCUT HESAPTAN YENİ APARTMAN/SİTE OLUŞTURMA
//
//  Giriş yapmış bir kullanıcı yeni bir hesap açmadan kendi ana
//  hesabına bağlı yeni bir apartman veya site oluşturabilir.
// ============================================================
require_once 'config.php';
require_once 'includes/functions.php';

$kullanici = giris_kontrol();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /ayarlar.php');
    exit;
}
csrf_kontrol();

$geri = $_POST['geri'] ?? '/ayarlar.php';
if (!preg_match('#^/[a-z0-9_]+\.php(\?[a-z0-9_=&%-]*)?$#i', $geri)) {
    $geri = '/ayarlar.php';
}

if (!site_semasi_hazir_mi()) {
    flash('Çoklu apartman desteği henüz etkin değil. Veritabanı göçü uygulanmalıdır.', 'hata');
    header('Location: ' . $geri);
    exit;
}

if (function_exists('hiz_limiti_gec') && !hiz_limiti_gec('site_olustur:' . $kullanici['id'], 10, 3600)) {
    flash('Çok fazla apartman oluşturma denemesi yaptınız. Lütfen bir süre sonra tekrar deneyin.', 'hata');
    header('Location: ' . $geri);
    exit;
}

$apartman_adi     = (string)($_POST['apartman_adi'] ?? '');
$tip              = trim((string)($_POST['tip'] ?? 'apartman'));
$toplam_daire     = (int)($_POST['toplam_daire'] ?? 1);
$varsayilan_aidat = (float)str_replace(',', '.', (string)($_POST['varsayilan_aidat'] ?? '500'));
$adres            = (string)($_POST['adres'] ?? '');
$telefon          = (string)($_POST['telefon'] ?? '');

try {
    $yeni_site_id = yeni_site_olustur(
        (int)$kullanici['id'],
        $apartman_adi,
        $tip,
        $toplam_daire,
        $varsayilan_aidat,
        $adres,
        $telefon
    );

    $ad_buyuk = buyuk($apartman_adi);
    $_SESSION['aktif_site_id'] = $yeni_site_id;
    $_SESSION['apartman_adi']  = $ad_buyuk;
    $_SESSION['toplam_daire']  = $toplam_daire;

    flash($ad_buyuk . ' apartmanı oluşturuldu ve aktif apartman olarak seçildi.');
    header('Location: /dashboard.php');
    exit;
} catch (InvalidArgumentException $ex) {
    flash($ex->getMessage(), 'hata');
    header('Location: ' . $geri);
    exit;
} catch (Throwable $ex) {
    error_log('Yeni site oluşturma hatası: ' . $ex->getMessage());
    flash('Apartman oluşturulurken bir hata oluştu. Lütfen tekrar deneyin.', 'hata');
    header('Location: ' . $geri);
    exit;
}
