<?php
// ============================================================
//  includes/functions.php — ORTAK FONKSİYONLAR
// ============================================================

require_once __DIR__ . '/../config.php';
// varsayilanlar.php, config.php'de tanımlanmamış ayarlara güvenli
// varsayılan verir. config.php sunucuya deploy EDİLMEDİĞİ için, koda
// eklenen yeni bir ayar sabiti olmadan da sistem çalışmaya devam eder.
require_once __DIR__ . '/varsayilanlar.php';
require_once __DIR__ . '/denetim.php';
require_once __DIR__ . '/hiz_limiti.php';
require_once __DIR__ . '/platform.php';
require_once __DIR__ . '/operasyon.php';
require_once __DIR__ . '/arsiv.php';
require_once __DIR__ . '/mali_yil.php';

// ─── Şema hazırlık kontrolü ─────────────────────────────────
// Dosyalar sunucuya kopyalandıktan sonra göç (migration) elle
// çalıştırılır. Bu iki adım arasında e-posta sütunu henüz yokken
// sistemin ölümcül hata vermesini önler: e-posta özellikleri sessizce
// devre dışı kalır, uygulamanın geri kalanı çalışmaya devam eder.
function eposta_semasi_hazir_mi(): bool {
    static $hazir = null;
    if ($hazir !== null) return $hazir;
    try {
        db()->query("SELECT eposta FROM kullanicilar LIMIT 0");
        $hazir = true;
    } catch (Throwable $ex) {
        $hazir = false;
    }
    return $hazir;
}

// ─── Güvenlik Header'ları ───────────────────────────────────
function guvenlik_headerlari(): void {
    if (headers_sent()) return;
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: frame-ancestors 'self'");
}

// ─── Oturum Başlat ──────────────────────────────────────────
function oturum_baslat(): void {
    guvenlik_headerlari();
    if (session_status() === PHP_SESSION_NONE) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        ini_set('session.cookie_httponly', 1);
        ini_set('session.cookie_samesite', 'Lax');
        ini_set('session.cookie_secure', $https ? 1 : 0);
        session_start();
    }
}

// ─── "Beni Hatırla" — kalıcı oturum çerezi ──────────────────
// Selector/validator deseni: çerezde açıkça duran "seçici" ile DB'de
// satır bulunur, gizli "doğrulayıcı" ise hiçbir zaman düz metin
// saklanmaz — yalnızca hash'i tutulur ve hash_equals ile karşılaştırılır.
// Her kullanımda jeton rotasyona sokulur (eski satır silinir, yenisi
// yazılır) — çerez çalınsa bile tekrar kullanılabilirlik penceresi
// tek seferle sınırlı kalır.
const HATIRLAMA_COOKIE = 'ays_hatirla';
const HATIRLAMA_GUN    = 30;

function hatirlama_tablosunu_hazirla(): void {
    db()->exec("
        CREATE TABLE IF NOT EXISTS hatirlama_jetonlari (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            kullanici_id INT UNSIGNED NOT NULL,
            secici VARCHAR(24) NOT NULL,
            dogrulayici_hash VARCHAR(64) NOT NULL,
            son_kullanim DATETIME NOT NULL,
            olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_secici (secici),
            KEY fk_hatirlama_kullanici (kullanici_id),
            CONSTRAINT fk_hatirlama_kullanici FOREIGN KEY (kullanici_id)
                REFERENCES kullanicilar (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci
    ");
}

function hatirlama_cerez_ayarlari(int $gecerlilik_saniye): array {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    return [
        'expires'  => time() + $gecerlilik_saniye,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

// Girişte "Beni Hatırla" işaretliyse çağrılır: yeni jeton üretir, DB'ye
// hash'ini yazar, ham değeri (seçici:doğrulayıcı) çerez olarak ayarlar.
function hatirlama_jetonu_baslat(int $kullanici_id): void {
    hatirlama_tablosunu_hazirla();
    $secici       = bin2hex(random_bytes(9));
    $dogrulayici  = bin2hex(random_bytes(32));
    $son_kullanim = date('Y-m-d H:i:s', time() + HATIRLAMA_GUN * 86400);

    db()->prepare("INSERT INTO hatirlama_jetonlari (kullanici_id, secici, dogrulayici_hash, son_kullanim) VALUES (?,?,?,?)")
        ->execute([$kullanici_id, $secici, hash('sha256', $dogrulayici), $son_kullanim]);

    setcookie(HATIRLAMA_COOKIE, $secici . ':' . $dogrulayici, hatirlama_cerez_ayarlari(HATIRLAMA_GUN * 86400));
}

// Aktif oturum yoksa "Beni Hatırla" çerezinden sessizce oturum kurmayı
// dener. Başarılıysa $_SESSION doldurulur, jeton rotasyona sokulur ve
// true döner; aksi halde (çerez yok/geçersiz/süresi dolmuş) false döner.
function oturumu_hatirlama_ile_dene(): bool {
    if (!empty($_SESSION['kullanici_id'])) return true;
    if (empty($_COOKIE[HATIRLAMA_COOKIE]) || !str_contains($_COOKIE[HATIRLAMA_COOKIE], ':')) return false;

    [$secici, $dogrulayici] = explode(':', $_COOKIE[HATIRLAMA_COOKIE], 2);

    hatirlama_tablosunu_hazirla();
    $stmt = db()->prepare("
        SELECT hj.id, hj.kullanici_id, hj.dogrulayici_hash,
               k.kullanici_adi, k.apartman_adi, k.toplam_daire, k.tema
        FROM hatirlama_jetonlari hj
        JOIN kullanicilar k ON k.id = hj.kullanici_id
        WHERE hj.secici = ? AND hj.son_kullanim > NOW()
    ");
    $stmt->execute([$secici]);
    $jeton = $stmt->fetch();

    if (!$jeton || !hash_equals($jeton['dogrulayici_hash'], hash('sha256', $dogrulayici))) {
        hatirlama_cerezini_temizle(); // gecersiz/calinmis olabilecek cerezi temizle
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['kullanici_id']  = (int)$jeton['kullanici_id'];
    $_SESSION['kullanici_adi'] = $jeton['kullanici_adi'];
    $_SESSION['apartman_adi']  = $jeton['apartman_adi'];
    $_SESSION['toplam_daire']  = (int)$jeton['toplam_daire'];
    $_SESSION['tema']          = $jeton['tema'] ?? 'koyu';
    $_SESSION['son_islem']     = time();
    unset($_SESSION['oturum_gorulen_duyurular']);

    db()->prepare("DELETE FROM hatirlama_jetonlari WHERE id=?")->execute([$jeton['id']]);
    hatirlama_jetonu_baslat((int)$jeton['kullanici_id']);

    return true;
}

// Çıkışta ya da geçersiz/çalıntı jeton tespit edildiğinde çağrılır.
function hatirlama_cerezini_temizle(): void {
    if (!empty($_COOKIE[HATIRLAMA_COOKIE])) {
        $secici = explode(':', $_COOKIE[HATIRLAMA_COOKIE], 2)[0] ?? '';
        if ($secici !== '') {
            hatirlama_tablosunu_hazirla();
            db()->prepare("DELETE FROM hatirlama_jetonlari WHERE secici=?")->execute([$secici]);
        }
    }
    setcookie(HATIRLAMA_COOKIE, '', hatirlama_cerez_ayarlari(-3600));
    unset($_COOKIE[HATIRLAMA_COOKIE]);
}

// ─── Giriş Kontrolü ─────────────────────────────────────────
function giris_kontrol(): array {
    oturum_baslat();

    $suresi_doldu = !empty($_SESSION['kullanici_id'])
        && !empty($_SESSION['son_islem'])
        && (time() - $_SESSION['son_islem']) > SESSION_SURE;

    if (empty($_SESSION['kullanici_id']) || $suresi_doldu) {
        if ($suresi_doldu) {
            session_unset();
            session_destroy();
            // session_destroy() sonrası session "aktif" sayılmaz; oturumu_hatirlama_ile_dene()
            // içindeki session_regenerate_id() çalışabilsin diye taze bir oturum başlatılır.
            session_start();
        }
        if (!oturumu_hatirlama_ile_dene()) {
            header('Location: /login.php' . ($suresi_doldu ? '?mesaj=suresi_doldu' : ''));
            exit;
        }
    }

    $_SESSION['son_islem'] = time();
    $kullanici_id = (int)$_SESSION['kullanici_id'];

    platform_erisim_kontrolu($kullanici_id);

    // Site modeli göçü uygulanmadıysa eski (tek site) davranışına düş.
    if (!site_semasi_hazir_mi()) {
        return [
            'id'            => $kullanici_id,
            'kullanici_adi' => $_SESSION['kullanici_adi'],
            'apartman_adi'  => $_SESSION['apartman_adi'],
            'site_id'       => $kullanici_id, // göç öncesi site_id = kullanici_id
            'site_adi'      => $_SESSION['apartman_adi'],
            'rol'           => 'yonetici',
            'site_sayisi'   => 1,
            'toplam_daire'  => (int)$_SESSION['toplam_daire'],
            'tema'          => $_SESSION['tema'] ?? 'koyu',
        ];
    }

    $site = aktif_site_belirle($kullanici_id);
    if ($site === null) {
        // Kullanıcının yetkili olduğu hiçbir site yok — veri tutarsızlığı.
        http_response_code(500);
        error_log("Kullanıcı #$kullanici_id için aktif site bulunamadı.");
        die('<div style="font-family:sans-serif;padding:40px">'
          . '<h2>Hesabınıza tanımlı bir apartman/site bulunamadı</h2>'
          . '<p>Lütfen yönetici ile iletişime geçin.</p>'
          . '<p><a href="/cikis.php">Çıkış yap</a></p></div>');
    }

    return [
        'id'            => $kullanici_id,
        'kullanici_adi' => $_SESSION['kullanici_adi'],
        // 'apartman_adi' anahtarı geriye dönük uyumluluk için korunuyor:
        // header, yazdırma şablonları ve WhatsApp metni bunu kullanıyor.
        'apartman_adi'  => $site['ad'],
        'site_id'       => (int)$site['id'],
        'site_adi'      => $site['ad'],
        'site_tipi'     => $site['tip'],
        'rol'           => $site['rol'],
        'site_sayisi'   => (int)$site['site_sayisi'],
        'toplam_daire'  => (int)$site['toplam_daire'],
        'tema'          => $_SESSION['tema'] ?? 'koyu',
    ];
}

// ─── Platform düzeyi erişim kontrolü ────────────────────────
// giris_kontrol() içinden her istekte çağrılır. İki şeyi zorlar:
//
//  1. BAKIM MODU — açıkken normal kullanıcı panele giremez. Süper
//     admin ve destek girebilir; aksi halde bakım modunu kapatacak
//     kişi de dışarıda kalırdı.
//
//  2. SALT-OKUNUR KİMLİĞE BÜRÜNME — süper admin bir kullanıcının
//     ekranını görürken varsayılan olarak HİÇBİR ŞEY YAZAMAZ. Kontrol
//     tek noktada, POST düzeyinde yapılır: her panel sayfası
//     giris_kontrol() ile başladığı için yeni bir sayfa eklendiğinde
//     bu koruma kendiliğinden geçerli olur — tek tek hatırlanması
//     gereken bir kontrol bırakılmaz.
function platform_erisim_kontrolu(int $kullanici_id): void
{
    if (!platform_semasi_hazir_mi()) return;

    if (kimlige_burunuluyor_mu()
        && $_SERVER['REQUEST_METHOD'] === 'POST'
        && !burunme_yazabilir_mi()) {
        denetim_yaz('burunme_yazma_reddedildi', 'kullanici', $kullanici_id,
                    ['yol' => $_SERVER['PHP_SELF'] ?? '']);
        http_response_code(403);
        die('<div style="font-family:sans-serif;padding:40px;max-width:520px">'
          . '<h2>Bu oturum salt-okunur</h2>'
          . '<p>Kullanıcı adına görüntüleme sırasında veri değiştirilemez. '
          . 'Yazma yetkisi gerekiyorsa yönetim panelinden açılmalıdır.</p>'
          . '<p><a href="/yonetim/burun.php?islem=bitir">Görüntülemeyi bitir</a></p></div>');
    }

    if (!bakim_modu_aktif_mi()) return;

    // Bürünme sırasında rol kontrolü HEDEF kullanıcıya bakar; gerçek
    // aktör süper admindir. Panelde kimliği doğrulanmış bir yönetici
    // (yonetim_id) varsa bakım modu onu engellemez.
    if (!empty($_SESSION['yonetim_id'])) return;

    if (!platform_yetkili_mi(platform_rolu($kullanici_id))) {
        bakim_sayfasi_goster();
    }
}

// ─── Site (çoklu apartman) desteği ──────────────────────────
// Göç 003 uygulanmadan da sistem çalışsın diye şema kontrolü.
function site_semasi_hazir_mi(): bool {
    static $hazir = null;
    if ($hazir !== null) return $hazir;
    try {
        db()->query("SELECT id FROM siteler LIMIT 0");
        $hazir = true;
    } catch (Throwable $ex) {
        $hazir = false;
    }
    return $hazir;
}

// Aktif siteyi belirler ve DOĞRULAR.
//
// GÜVENLİK — sistemdeki en kritik kontrol: Aktif site yalnızca
// kullanici_site_yetkileri tablosunda eşleşen bir satır varsa kabul
// edilir. Bu doğrulama olmadan, oturumdaki site_id değiştirilerek
// başka bir apartmanın tüm mali verisine erişilebilirdi.
function aktif_site_belirle(int $kullanici_id): ?array {
    $istenen = (int)($_SESSION['aktif_site_id'] ?? 0);

    $sorgu = "
        SELECT s.id, s.ad, s.tip, s.toplam_daire, y.rol,
               (SELECT COUNT(*) FROM kullanici_site_yetkileri y2
                 WHERE y2.kullanici_id = ? AND y2.durum = 'aktif') AS site_sayisi
        FROM kullanici_site_yetkileri y
        JOIN siteler s ON s.id = y.site_id
        WHERE y.kullanici_id = ? AND y.durum = 'aktif' AND s.durum = 'aktif'
    ";

    if ($istenen > 0) {
        $st = db()->prepare($sorgu . " AND y.site_id = ?");
        $st->execute([$kullanici_id, $kullanici_id, $istenen]);
        if ($kayit = $st->fetch()) {
            $_SESSION['aktif_site_id'] = (int)$kayit['id'];
            return $kayit;
        }
        // İstenen site artık erişilebilir değil → varsayılana düş
    }

    $st = db()->prepare($sorgu . " ORDER BY s.ad LIMIT 1");
    $st->execute([$kullanici_id, $kullanici_id]);
    if ($kayit = $st->fetch()) {
        $_SESSION['aktif_site_id'] = (int)$kayit['id'];
        return $kayit;
    }
    return null;
}

// Kullanıcının yetkili olduğu tüm siteler (site seçici için).
function kullanici_siteleri(int $kullanici_id): array {
    if (!site_semasi_hazir_mi()) return [];
    $st = db()->prepare("
        SELECT s.id, s.ad, s.tip, y.rol
        FROM kullanici_site_yetkileri y
        JOIN siteler s ON s.id = y.site_id
        WHERE y.kullanici_id = ? AND y.durum = 'aktif' AND s.durum = 'aktif'
        ORDER BY s.ad
    ");
    $st->execute([$kullanici_id]);
    return $st->fetchAll();
}

// Bir sitenin blokları.
function site_bloklari(int $site_id): array {
    if (!site_semasi_hazir_mi()) return [];
    $st = db()->prepare("SELECT id, ad, sira FROM bloklar WHERE site_id = ? ORDER BY sira, ad");
    $st->execute([$site_id]);
    return $st->fetchAll();
}

// Formdan gelen blok id'sini DOĞRULAR: yalnızca verilen siteye ait bir
// blok kabul edilir. Bu kontrol olmadan kullanıcı, formu değiştirerek
// dairesini başka bir apartmanın bloğuna bağlayabilirdi.
// Geçersiz/boş değerde null döner (daire bloksuz kalır, hata vermez).
function gecerli_blok_id(int $site_id, mixed $istenen): ?int {
    if (!site_semasi_hazir_mi()) return null;
    $istenen = (int)$istenen;
    if ($istenen <= 0) return null;

    $st = db()->prepare("SELECT id FROM bloklar WHERE id = ? AND site_id = ?");
    $st->execute([$istenen, $site_id]);
    return $st->fetch() ? $istenen : null;
}

// Daire etiketi: blok varsa "A BLOK #1", yoksa "#1". Aynı numaralı
// daireler farklı bloklarda bulunabildiği için numara tek başına belirsizdir.
function daire_etiketi(mixed $blok_adi, mixed $daire_no): string {
    $no = '#' . e($daire_no);
    return ($blok_adi !== null && $blok_adi !== '') ? e_buyuk($blok_adi) . ' ' . $no : $no;
}

// ─── Daire numarası / tipi / kat ────────────────────────────
// Göç 009 uygulanmış mı? (daire_no serbest metin + tip sütunu.) Göçten
// önce deploy edilirse uygulama eski, yalnızca-sayı davranışına düşer.
function daire_esnek_no_hazir_mi(): bool {
    static $hazir = null;
    if ($hazir !== null) return $hazir;
    try {
        db()->query("SELECT tip FROM daireler LIMIT 0");
        $hazir = true;
    } catch (Throwable $ex) {
        $hazir = false;
    }
    return $hazir;
}

const DAIRE_TIPLERI = [
    'normal'       => 'Normal',
    'dubleks'      => 'Dubleks',
    'ters_dubleks' => 'Ters dubleks',
    'dukkan'       => 'Dükkân',
];

// Formdan gelen daire tipini doğrular; geçersizse 'normal'.
function gecerli_daire_tipi(mixed $tip): string {
    $tip = (string)$tip;
    return array_key_exists($tip, DAIRE_TIPLERI) ? $tip : 'normal';
}

// Daire numarasını temizler/doğrular. Geçersizse null döner.
// Serbest metin: 1, 12, -1, Z1, B-1, 5/A … (en çok 20 karakter, büyük harfe çevrilir).
function daire_no_temizle(mixed $girdi): ?string {
    $no = buyuk(trim((string)$girdi));
    if (!daire_esnek_no_hazir_mi()) {
        // Göç öncesi: sütun hâlâ sayı → yalnızca tam sayı kabul et.
        return preg_match('/^[0-9]{1,9}$/', $no) ? (string)(int)$no : null;
    }
    return preg_match('/^-?[\p{L}\p{N}][\p{L}\p{N} .\/-]{0,18}$/u', $no) ? $no : null;
}

// Geçersiz daire numarası için kullanıcıya gösterilen mesaj.
function daire_no_hata_mesaji(): string {
    return daire_esnek_no_hazir_mi()
        ? 'Geçersiz daire numarası. Harf, rakam, boşluk ve - . / kullanabilirsiniz (en çok 20 karakter).'
        : 'Daire numarası yalnızca sayı olabilir (harfli/eksi numaralar için şema göçü 009 uygulanmalı).';
}

// Daire listelerinde doğal sıralama: sayıyla başlayan numaralar sayısal
// sırayla (-1, 1, 2, 2-D, 3, 10), sayıyla başlamayanlar (B-1, Z1) sonda.
function daire_sirala_sql(string $alias = 'd'): string {
    $c = $alias !== '' ? $alias . '.daire_no' : 'daire_no';
    return "($c REGEXP '^-?[0-9]') DESC, "
         . "CASE WHEN $c REGEXP '^-?[0-9]' THEN CAST($c AS SIGNED) END, $c";
}

// Daire listelerinin ortak sırası: ÖNCE daire numarası, aynı numara birden
// çok blokta varsa blok sırası. Blok bazlı görünüm için blok sekmeleri var.
// Sorguda `daireler d` ve `LEFT JOIN bloklar b` bulunmalıdır.
function daire_liste_sirasi_sql(): string {
    return daire_sirala_sql('d') . ', COALESCE(b.sira, 32767), b.ad';
}

// Kat etiketi: -1 → "Bodrum (-1. Kat)", 0 → "Zemin", 3 → "3. Kat".
function kat_etiketi(mixed $kat): string {
    if ($kat === null || $kat === '') return '—';
    $k = (int)$kat;
    if ($k < 0) return 'Bodrum (' . $k . '. Kat)';
    if ($k === 0) return 'Zemin';
    return $k . '. Kat';
}

// Blok sekme çubuğu: site birden fazla blok içeriyorsa "Tümü / A Blok /
// B Blok …" süzme düğmelerini çizer (tek bloklu sitede hiçbir şey çizmez).
// Süzme tarayıcıda yapılır; $hedef CSS seçicisindeki <tbody> içinde
// data-blok="<blok_id>" taşıyan (bloksuz için 0) <tr>'ler gizlenir/gösterilir.
// $satirlar yalnızca sekme sayılarını hesaplamak içindir ('blok_id' alanı).
// $sayac, varsa güncellenecek öğenin seçicisidir (data-sonek ile birlikte).
function blok_sekmeleri(array $bloklar, array $satirlar, string $hedef, string $sayac = ''): void {
    if (count($bloklar) < 2) return;

    $adet = [];
    foreach ($satirlar as $r) {
        $k = (int)($r['blok_id'] ?? 0);
        $adet[$k] = ($adet[$k] ?? 0) + 1;
    }
    $sekmeler = [['tumu', 'Tümü', count($satirlar)]];
    foreach ($bloklar as $b) {
        $sekmeler[] = [(string)(int)$b['id'], e_buyuk($b['ad']), $adet[(int)$b['id']] ?? 0];
    }
    if (!empty($adet[0])) $sekmeler[] = ['0', 'Bloksuz', $adet[0]];

    echo '<div class="blok-sekmeleri no-print" role="tablist" data-hedef="' . e($hedef) . '"'
       . ($sayac !== '' ? ' data-sayac="' . e($sayac) . '"' : '') . '>';
    foreach ($sekmeler as [$deger, $etiket, $say]) {
        echo '<button type="button" class="filter-tab" role="tab" data-filtre="' . e($deger) . '">'
           . $etiket . ' <span class="blok-sekme-say">' . (int)$say . '</span></button>';
    }
    echo '</div>';

    static $betik_yazildi = false;
    if ($betik_yazildi) return;
    $betik_yazildi = true;
    echo <<<'HTML'
<script>
// Sekme çubuğu tablodan ÖNCE çizildiği için süzme sayfa yüklenince bağlanır.
document.addEventListener('DOMContentLoaded', function () {
document.querySelectorAll('.blok-sekmeleri').forEach(function (bar) {
  var hedef = document.querySelector(bar.dataset.hedef);
  if (!hedef) return;
  var sayac = bar.dataset.sayac ? document.querySelector(bar.dataset.sayac) : null;
  var anahtar = 'blokSekme:' + location.pathname + ':' + bar.dataset.hedef;
  var dugmeler = Array.prototype.slice.call(bar.querySelectorAll('.filter-tab'));

  function uygula(f) {
    var say = 0;
    hedef.querySelectorAll('tr[data-blok]').forEach(function (tr) {
      var goster = f === 'tumu' || tr.dataset.blok === f;
      tr.style.display = goster ? '' : 'none';
      if (goster) say++;
    });
    dugmeler.forEach(function (d) {
      var aktif = d.dataset.filtre === f;
      d.classList.toggle('active', aktif);
      d.setAttribute('aria-selected', aktif ? 'true' : 'false');
    });
    if (sayac) sayac.textContent = say + (sayac.dataset.sonek || '');
    try { sessionStorage.setItem(anahtar, f); } catch (e) {}
  }

  dugmeler.forEach(function (d) {
    d.addEventListener('click', function () { uygula(d.dataset.filtre); });
  });
  var kayitli = 'tumu';
  try { kayitli = sessionStorage.getItem(anahtar) || 'tumu'; } catch (e) {}
  if (!dugmeler.some(function (d) { return d.dataset.filtre === kayitli; })) kayitli = 'tumu';
  uygula(kayitli);
});
});
</script>
HTML;
}

// ─── Çoklu apartman / rol / yetki yönetimi ──────────────────
const SITE_ROLLERI = ['yonetici', 'muhasebe', 'denetci'];

function site_yoneticisi_mi(array $kullanici): bool {
    return ($kullanici['rol'] ?? 'yonetici') === 'yonetici';
}

function site_rol_etiketi(string $rol): string {
    return match ($rol) {
        'yonetici' => 'Yönetici',
        'muhasebe' => 'Muhasebe',
        'denetci'  => 'Denetçi',
        default    => $rol,
    };
}

// Bir sitenin tüm yetkili kayıtlarını (aktif + pasif) rol ve kullanıcı adına
// göre sıralı döndürür.
function site_yetkilileri(int $site_id): array {
    if (!site_semasi_hazir_mi()) return [];
    $eposta_sec = eposta_semasi_hazir_mi() ? 'k.eposta' : 'NULL AS eposta';
    $st = db()->prepare("
        SELECT y.id, y.kullanici_id, y.rol, y.durum, y.olusturma,
               k.kullanici_adi, {$eposta_sec}
        FROM kullanici_site_yetkileri y
        JOIN kullanicilar k ON k.id = y.kullanici_id
        WHERE y.site_id = ?
        ORDER BY y.durum ASC,
                 CASE y.rol
                     WHEN 'yonetici' THEN 1
                     WHEN 'muhasebe' THEN 2
                     ELSE 3
                 END,
                 k.kullanici_adi ASC
    ");
    $st->execute([$site_id]);
    return $st->fetchAll();
}

// Giriş yapmış mevcut bir kullanıcı için yeni bir apartman/site oluşturur,
// 'Ana Blok' ve daireleri tohumlar, kullanıcıyı yönetici olarak atar.
function yeni_site_olustur(
    int $kullanici_id,
    string $ad,
    string $tip = 'apartman',
    int $toplam_daire = 1,
    float $varsayilan_aidat = 500.0,
    string $adres = '',
    string $telefon = ''
): int {
    if (!site_semasi_hazir_mi()) {
        throw new RuntimeException('Çoklu apartman şeması henüz uygulanmamış.');
    }

    $ad_temiz = buyuk($ad);
    if ($ad_temiz === '') {
        throw new InvalidArgumentException('Apartman / site adı zorunludur.');
    }
    if (!in_array($tip, ['apartman', 'site'], true)) {
        throw new InvalidArgumentException('Geçersiz yapı tipi.');
    }
    if ($toplam_daire < 1 || $toplam_daire > 200) {
        throw new InvalidArgumentException('Toplam daire sayısı 1 ile 200 arasında olmalıdır.');
    }
    if ($varsayilan_aidat < 0) {
        throw new InvalidArgumentException('Varsayılan aidat tutarı 0 veya daha büyük olmalıdır.');
    }

    $adres_temiz   = buyuk($adres);
    $telefon_temiz = trim($telefon);
    $adres_db      = $adres_temiz !== '' ? $adres_temiz : null;
    $telefon_db    = $telefon_temiz !== '' ? $telefon_temiz : null;

    $pdo = db();
    $islem_baslatildi = !$pdo->inTransaction();
    if ($islem_baslatildi) {
        $pdo->beginTransaction();
    }

    try {
        $pdo->prepare("INSERT INTO siteler (ad, tip, adres, telefon, toplam_daire) VALUES (?, ?, ?, ?, ?)")
            ->execute([$ad_temiz, $tip, $adres_db, $telefon_db, $toplam_daire]);
        $site_id = (int)$pdo->lastInsertId();

        $pdo->prepare("INSERT INTO kullanici_site_yetkileri (kullanici_id, site_id, rol, durum) VALUES (?, ?, 'yonetici', 'aktif')")
            ->execute([$kullanici_id, $site_id]);

        $pdo->prepare("INSERT INTO bloklar (site_id, ad, sira) VALUES (?, 'Ana Blok', 1)")
            ->execute([$site_id]);
        $blok_id = (int)$pdo->lastInsertId();

        $ins = $pdo->prepare("INSERT INTO daireler (site_id, blok_id, daire_no, aylik_aidat) VALUES (?, ?, ?, ?)");
        for ($i = 1; $i <= $toplam_daire; $i++) {
            $ins->execute([$site_id, $blok_id, $i, $varsayilan_aidat]);
        }

        if ($islem_baslatildi && $pdo->inTransaction()) {
            $pdo->commit();
        }
    } catch (Throwable $ex) {
        if ($islem_baslatildi && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }

    if (function_exists('denetim_yaz')) {
        denetim_yaz(
            'site_olusturuldu',
            'site',
            $site_id,
            ['ad' => $ad_temiz, 'tip' => $tip, 'toplam_daire' => $toplam_daire],
            $kullanici_id,
            $site_id
        );
    }

    return $site_id;
}

// Var olan bir kullanıcı hesabını (kullanıcı adı veya e-posta ile) siteye atar.
function site_yetkili_ata(int $site_id, int $islem_yapan_id, string $hedef_tanim, string $rol = 'yonetici'): array {
    if (!site_semasi_hazir_mi()) {
        return ['ok' => false, 'mesaj' => 'Çoklu apartman şeması henüz uygulanmamış.'];
    }
    if (!in_array($rol, SITE_ROLLERI, true)) {
        return ['ok' => false, 'mesaj' => 'Geçersiz yetki rolü.'];
    }

    $hedef_tanim = trim($hedef_tanim);
    if ($hedef_tanim === '') {
        return ['ok' => false, 'mesaj' => 'Kullanıcı adı veya e-posta adresi zorunludur.'];
    }

    $db = db();
    if (eposta_semasi_hazir_mi() && str_contains($hedef_tanim, '@')) {
        $st = $db->prepare("SELECT id, kullanici_adi FROM kullanicilar WHERE LOWER(eposta) = LOWER(?) LIMIT 1");
        $st->execute([$hedef_tanim]);
    } else {
        $st = $db->prepare("SELECT id, kullanici_adi FROM kullanicilar WHERE kullanici_adi = ? LIMIT 1");
        $st->execute([$hedef_tanim]);
    }
    $hedef = $st->fetch();

    if (!$hedef) {
        return ['ok' => false, 'mesaj' => 'Bu kullanıcı adı veya e-posta ile kayıtlı hesap bulunamadı.'];
    }

    $hedef_id = (int)$hedef['id'];
    $mevcut_st = $db->prepare("SELECT id, rol, durum FROM kullanici_site_yetkileri WHERE kullanici_id = ? AND site_id = ? LIMIT 1");
    $mevcut_st->execute([$hedef_id, $site_id]);
    $mevcut = $mevcut_st->fetch();

    if ($mevcut) {
        if ($mevcut['durum'] === 'aktif') {
            return ['ok' => false, 'mesaj' => 'Bu kullanıcı zaten bu apartmanda yetkili.'];
        }
        $db->prepare("UPDATE kullanici_site_yetkileri SET rol = ?, durum = 'aktif' WHERE id = ?")
            ->execute([$rol, (int)$mevcut['id']]);
    } else {
        $db->prepare("INSERT INTO kullanici_site_yetkileri (kullanici_id, site_id, rol, durum) VALUES (?, ?, ?, 'aktif')")
            ->execute([$hedef_id, $site_id, $rol]);
    }

    if (function_exists('denetim_yaz')) {
        denetim_yaz(
            'site_yetkili_eklendi',
            'site',
            $site_id,
            ['hedef_kullanici_id' => $hedef_id, 'hedef_kullanici_adi' => $hedef['kullanici_adi'], 'rol' => $rol],
            $islem_yapan_id,
            $site_id
        );
    }

    return [
        'ok'    => true,
        'mesaj' => $hedef['kullanici_adi'] . ' hesabına ' . site_rol_etiketi($rol) . ' yetkisi verildi.',
    ];
}

// Aktif bir site yetkilisinin rolünü günceller (son yönetici korumalı).
function site_yetkili_rol_guncelle(int $site_id, int $islem_yapan_id, int $hedef_kullanici_id, string $yeni_rol): array {
    if (!site_semasi_hazir_mi()) {
        return ['ok' => false, 'mesaj' => 'Çoklu apartman şeması henüz uygulanmamış.'];
    }
    if (!in_array($yeni_rol, SITE_ROLLERI, true)) {
        return ['ok' => false, 'mesaj' => 'Geçersiz yetki rolü.'];
    }

    $db = db();
    $st = $db->prepare("
        SELECT y.id, y.rol, k.kullanici_adi
        FROM kullanici_site_yetkileri y
        JOIN kullanicilar k ON k.id = y.kullanici_id
        WHERE y.site_id = ? AND y.kullanici_id = ? AND y.durum = 'aktif'
        LIMIT 1
    ");
    $st->execute([$site_id, $hedef_kullanici_id]);
    $mevcut = $st->fetch();

    if (!$mevcut) {
        return ['ok' => false, 'mesaj' => 'Aktif yetki kaydı bulunamadı.'];
    }

    if ($mevcut['rol'] === $yeni_rol) {
        return ['ok' => true, 'mesaj' => $mevcut['kullanici_adi'] . ' zaten ' . site_rol_etiketi($yeni_rol) . ' rolünde.'];
    }

    if ($mevcut['rol'] === 'yonetici' && $yeni_rol !== 'yonetici') {
        $sayim = $db->prepare("
            SELECT COUNT(*) FROM kullanici_site_yetkileri
            WHERE site_id = ? AND rol = 'yonetici' AND durum = 'aktif'
        ");
        $sayim->execute([$site_id]);
        if ((int)$sayim->fetchColumn() <= 1) {
            return ['ok' => false, 'mesaj' => 'Apartmanın son yöneticisinin yetkisi düşürülemez.'];
        }
    }

    $db->prepare("UPDATE kullanici_site_yetkileri SET rol = ? WHERE id = ? AND site_id = ?")
        ->execute([$yeni_rol, (int)$mevcut['id'], $site_id]);

    if (function_exists('denetim_yaz')) {
        denetim_yaz(
            'site_yetkili_guncellendi',
            'site',
            $site_id,
            [
                'hedef_kullanici_id'  => $hedef_kullanici_id,
                'hedef_kullanici_adi' => $mevcut['kullanici_adi'],
                'eski_rol'            => $mevcut['rol'],
                'yeni_rol'            => $yeni_rol,
            ],
            $islem_yapan_id,
            $site_id
        );
    }

    return [
        'ok'    => true,
        'mesaj' => $mevcut['kullanici_adi'] . ' rolü ' . site_rol_etiketi($yeni_rol) . ' olarak güncellendi.',
    ];
}

// Aktif bir site yetkilisinin erişimini pasife çeker (son yönetici ve tek-site korumalı).
function site_yetkili_kaldir(int $site_id, int $islem_yapan_id, int $hedef_kullanici_id): array {
    if (!site_semasi_hazir_mi()) {
        return ['ok' => false, 'mesaj' => 'Çoklu apartman şeması henüz uygulanmamış.'];
    }

    $db = db();
    $st = $db->prepare("
        SELECT y.id, y.rol, k.kullanici_adi
        FROM kullanici_site_yetkileri y
        JOIN kullanicilar k ON k.id = y.kullanici_id
        WHERE y.site_id = ? AND y.kullanici_id = ? AND y.durum = 'aktif'
        LIMIT 1
    ");
    $st->execute([$site_id, $hedef_kullanici_id]);
    $mevcut = $st->fetch();

    if (!$mevcut) {
        return ['ok' => false, 'mesaj' => 'Aktif yetki kaydı bulunamadı.'];
    }

    if ($mevcut['rol'] === 'yonetici') {
        $sayim = $db->prepare("
            SELECT COUNT(*) FROM kullanici_site_yetkileri
            WHERE site_id = ? AND rol = 'yonetici' AND durum = 'aktif'
        ");
        $sayim->execute([$site_id]);
        if ((int)$sayim->fetchColumn() <= 1) {
            return ['ok' => false, 'mesaj' => 'Apartmanın son yöneticisi kaldırılamaz. Önce başka bir yönetici atayın.'];
        }
    }

    if ($hedef_kullanici_id === $islem_yapan_id && count(kullanici_siteleri($islem_yapan_id)) <= 1) {
        return ['ok' => false, 'mesaj' => 'Erişiminiz olan tek apartmandan kendi yetkinizi kaldıramazsınız.'];
    }

    $db->prepare("UPDATE kullanici_site_yetkileri SET durum = 'pasif' WHERE id = ? AND site_id = ?")
        ->execute([(int)$mevcut['id'], $site_id]);

    if (function_exists('denetim_yaz')) {
        denetim_yaz(
            'site_yetkili_kaldirildi',
            'site',
            $site_id,
            [
                'hedef_kullanici_id'  => $hedef_kullanici_id,
                'hedef_kullanici_adi' => $mevcut['kullanici_adi'],
                'eski_rol'            => $mevcut['rol'],
            ],
            $islem_yapan_id,
            $site_id
        );
    }

    return [
        'ok'    => true,
        'mesaj' => $mevcut['kullanici_adi'] . ' kullanıcısının bu apartmandaki erişimi kaldırıldı.',
    ];
}

// ─── Para Formatı ────────────────────────────────────────────
function para(float $tutar): string {
    return '₺' . number_format($tutar, 2, ',', '.');
}

// ─── Tarih Formatı ───────────────────────────────────────────
function tarih_format(string $tarih): string {
    return $tarih ? date('d.m.Y', strtotime($tarih)) : '—';
}

// ─── Dönem Adı (2025-01 → Ocak 2025) ────────────────────────
$AYLAR = ['','Ocak','Şubat','Mart','Nisan','Mayıs','Haziran',
           'Temmuz','Ağustos','Eylül','Ekim','Kasım','Aralık'];

function donem_adi(string $donem): string {
    global $AYLAR;
    [$yil, $ay] = explode('-', $donem);
    return ($AYLAR[(int)$ay] ?? $ay) . ' ' . $yil;
}

// ─── XSS Güvenlik ────────────────────────────────────────────
function e(mixed $v): string {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

// ─── Türkçe Büyük Harf ──────────────────────────────────────
// PHP'nin mb_strtoupper()'ı ve JS'in toUpperCase()'i Türkçe nokta(sız)
// I kuralını (i→İ, ı→I) bilmez; önce bu iki harfi elle işaretleyip
// sonra mb_strtoupper çağırıyoruz.
function turkce_buyuk(string $s): string {
    $s = str_replace(['i', 'ı'], ['İ', 'I'], $s);
    return mb_strtoupper($s, 'UTF-8');
}

// Formdan gelen serbest metin alanlarını kaydetmeden önce normalize eder.
function buyuk(?string $s): string {
    return turkce_buyuk(trim((string)$s));
}

// Görüntülemede kullanılır: htmlspecialchars + Türkçe büyük harf.
// Bu özellikten önce küçük/karışık harfle kaydedilmiş eski verileri de
// büyük gösterir; veritabanındaki değeri fiilen değiştirmez.
function e_buyuk(mixed $v): string {
    return e(turkce_buyuk((string)($v ?? '')));
}

// ─── CSRF Token ──────────────────────────────────────────────
function csrf_token(): string {
    oturum_baslat();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_kontrol(): void {
    $beklenen = $_SESSION['csrf_token'] ?? '';
    if (empty($_POST['csrf_token']) || empty($beklenen) || !hash_equals($beklenen, $_POST['csrf_token'])) {
        http_response_code(403);
        die('Güvenlik hatası. Lütfen sayfayı yenileyin.');
    }
}

// ─── Dönem Listesi (son 12 ay) ───────────────────────────────
function donem_listesi(): array {
    $list = [];
    for ($i = 11; $i >= 0; $i--) {
        $list[] = date('Y-m', strtotime("-$i months"));
    }
    return $list;
}

// ─── Genişletilmiş Dönem Listesi (geçmiş 24 + gelecek 24 ay) ─
function donem_listesi_genisletilmis(): array {
    $list = [];
    for ($i = 23; $i >= -23; $i--) {
        $list[] = date('Y-m', strtotime("-$i months"));
    }
    return $list;
}

// ─── Bildirim Flash Mesajı ────────────────────────────────────
function flash(string $mesaj, string $tip = 'basari'): void {
    oturum_baslat();
    $_SESSION['flash'] = ['mesaj' => $mesaj, 'tip' => $tip];
}

function flash_goster(): string {
    oturum_baslat();
    if (empty($_SESSION['flash'])) return '';
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    $renk = $f['tip'] === 'basari' ? '#2ecc71' : ($f['tip'] === 'hata' ? '#e74c3c' : '#f39c12');
    $ikon = $f['tip'] === 'basari' ? '✓' : ($f['tip'] === 'hata' ? '✕' : '⚠');
    return sprintf(
        '<div class="flash flash-%s" style="background:%s20;border:1px solid %s40;color:%s">%s %s</div>',
        e($f['tip']), $renk, $renk, $renk, $ikon, e($f['mesaj'])
    );
}

// ─── Dashboard İstatistikleri ─────────────────────────────────
function istatistikler(int $site_id, string $donem): array {
    $db = db();

    // Daire sayısı
    $stmt = $db->prepare("SELECT COUNT(*) FROM daireler WHERE site_id = ?");
    $stmt->execute([$site_id]);
    $toplam_daire = (int)$stmt->fetchColumn();

    // Bu dönem aidatlar
    $stmt = $db->prepare("
        SELECT
            SUM(CASE WHEN durum='odendi' THEN tutar ELSE 0 END) AS tahsilat,
            SUM(CASE WHEN durum='bekliyor' OR durum='gecikme' THEN tutar ELSE 0 END) AS bekleyen,
            COUNT(CASE WHEN durum='odendi' THEN 1 END) AS odenen_daire,
            COUNT(CASE WHEN durum<>'odendi' THEN 1 END) AS bekleyen_daire
        FROM aidatlar
        WHERE site_id = ? AND donem = ?
    ");
    $stmt->execute([$site_id, $donem]);
    $aidat = $stmt->fetch();

    // Bu dönem giderler
    $stmt = $db->prepare("SELECT COALESCE(SUM(tutar),0) FROM giderler WHERE site_id = ? AND donem = ?");
    $stmt->execute([$site_id, $donem]);
    $gider = (float)$stmt->fetchColumn();

    $tahsilat = (float)($aidat['tahsilat'] ?? 0);
    return [
        'toplam_daire'   => $toplam_daire,
        'tahsilat'       => $tahsilat,
        'gider'          => $gider,
        'bakiye'         => $tahsilat - $gider,
        'odenen_daire'   => (int)($aidat['odenen_daire'] ?? 0),
        'bekleyen_daire' => (int)($aidat['bekleyen_daire'] ?? 0),
        'tahsilat_oran'  => $toplam_daire > 0
            ? round(((int)($aidat['odenen_daire'] ?? 0) / $toplam_daire) * 100)
            : 0,
    ];
}

// ─── Gider Kategorileri (kullanıcıya özel öneri listesi) ──────
// Tablo yoksa kendiliğinden oluşturur (ayrı bir migration adımı
// gerektirmez). Var olan tabloda tekrar çağrılması ucuzdur.
function gider_kategorileri_tablosunu_hazirla(): void {
    db()->exec("
        CREATE TABLE IF NOT EXISTS gider_kategorileri (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            kullanici_id INT UNSIGNED NOT NULL,
            ad VARCHAR(50) NOT NULL,
            olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_kullanici_kategori (kullanici_id, ad),
            KEY fk_giderkat_kullanici (kullanici_id),
            CONSTRAINT fk_giderkat_kullanici FOREIGN KEY (kullanici_id)
                REFERENCES kullanicilar (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci
    ");
}

// Bir kullanıcı için gider kategori önerileri: varsayılan liste +
// kullanıcının daha önce eklediği özel kategoriler + geçmişte
// giderler.kategori'de fiilen kullanılmış değerler (tekilleştirilmiş).
function gider_kategori_onerileri(int $site_id): array {
    $varsayilan = ['TEMİZLİK', 'ELEKTRİK', 'SU', 'DOĞALGAZ', 'ASANSÖR',
                   'BAHÇE', 'GÜVENLİK', 'TAMİRAT', 'YÖNETİM', 'SİGORTA', 'DİĞER'];

    $db = db();
    $ozel = $db->prepare("SELECT ad FROM gider_kategorileri WHERE site_id=? ORDER BY ad");
    $ozel->execute([$site_id]);
    $ozel = $ozel->fetchAll(PDO::FETCH_COLUMN);

    $gecmis = $db->prepare("SELECT DISTINCT kategori FROM giderler WHERE site_id=? AND kategori<>''");
    $gecmis->execute([$site_id]);
    $gecmis = $gecmis->fetchAll(PDO::FETCH_COLUMN);

    // Eski (bu özellikten önce) küçük/karışık harfle kaydedilmiş kategoriler
    // de büyük harfe çevrilip aynı listede tekilleştirilir.
    $tumu = [];
    foreach (array_merge($varsayilan, $ozel, $gecmis) as $ad) {
        $buyuk_ad = turkce_buyuk(trim((string)$ad));
        if ($buyuk_ad === '' || isset($tumu[$buyuk_ad])) continue;
        $tumu[$buyuk_ad] = $buyuk_ad;
    }
    $liste = array_values($tumu);
    natcasesort($liste);
    return array_values($liste);
}

// Yeni bir gider eklenirken kullanıcının özel kategori listesine kaydeder
// (varsayılan listedeki isimler için de zararsızdır — yalnızca kişisel
// öneri havuzunu büyütür, tekrar eklemede sessizce yok sayılır).
function gider_kategori_kaydet(int $site_id, string $ad): void {
    $ad = trim($ad);
    if ($ad === '') return;
    db()->prepare("INSERT IGNORE INTO gider_kategorileri (site_id, ad) VALUES (?, ?)")
        ->execute([$site_id, $ad]);
}

// ─── Gelir/Gider Trendi (dönem aralığı, en yeniden en eskiye) ─
function trend_verisi(int $site_id, string $baslangic, string $bitis): array {
    $db = db();

    // Dönem başına tahsilat toplamı — tek GROUP BY sorgusu
    $stmt = $db->prepare("
        SELECT donem, SUM(tutar) AS toplam
        FROM aidatlar
        WHERE site_id = ? AND durum = 'odendi' AND donem BETWEEN ? AND ?
        GROUP BY donem
    ");
    $stmt->execute([$site_id, $baslangic, $bitis]);
    $tahsilatlar = array_column($stmt->fetchAll(), 'toplam', 'donem');

    // Dönem başına gider toplamı — tek GROUP BY sorgusu
    $stmt = $db->prepare("
        SELECT donem, SUM(tutar) AS toplam
        FROM giderler
        WHERE site_id = ? AND donem BETWEEN ? AND ?
        GROUP BY donem
    ");
    $stmt->execute([$site_id, $baslangic, $bitis]);
    $giderler = array_column($stmt->fetchAll(), 'toplam', 'donem');

    $trend = [];
    $current = $bitis;
    while ($current >= $baslangic) {
        $tahsilat = (float)($tahsilatlar[$current] ?? 0);
        $gider    = (float)($giderler[$current] ?? 0);
        $trend[] = [
            'donem'    => $current,
            'ad'       => donem_adi($current),
            'tahsilat' => $tahsilat,
            'gider'    => $gider,
            'bakiye'   => $tahsilat - $gider,
        ];
        $current = date('Y-m', strtotime($current . '-01 -1 month'));
    }
    return $trend;
}
