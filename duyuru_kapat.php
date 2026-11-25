<?php
// ============================================================
//  duyuru_kapat.php — SİSTEM DUYURUSU KAPATMA UÇ NOKTASI
// ============================================================

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/platform.php';

$kullanici = giris_kontrol();
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'mesaj' => 'Yalnızca POST desteklenir.'], JSON_UNESCAPED_UNICODE);
    exit;
}

csrf_kontrol();

$duyuru_id = (int)($_POST['duyuru_id'] ?? 0);
$bir_daha_gosterme = !empty($_POST['bir_daha_gosterme']) && $_POST['bir_daha_gosterme'] !== '0';

if ($duyuru_id <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'mesaj' => 'Geçersiz duyuru.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['oturum_gorulen_duyurular']) || !is_array($_SESSION['oturum_gorulen_duyurular'])) {
    $_SESSION['oturum_gorulen_duyurular'] = [];
}
$_SESSION['oturum_gorulen_duyurular'][$duyuru_id] = true;

if ($bir_daha_gosterme) {
    duyuru_kalici_gizle((int)$kullanici['id'], $duyuru_id);
}

http_response_code(200);
echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
