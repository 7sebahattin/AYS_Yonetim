<?php
// ============================================================
//  ayarlar.php — HESAP & APARTMAN AYARLARI
// ============================================================
require_once 'config.php';
require_once 'includes/functions.php';
require_once 'includes/kimlik.php';
$sayfa_basligi = 'Ayarlar';

$kullanici = giris_kontrol();
$db = db();

$yonetici_mi = site_yoneticisi_mi($kullanici);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_kontrol();
    $islem = $_POST['islem'] ?? '';
    $yonlendir = '/ayarlar.php';

    if ($islem === 'apartman_guncelle') {
        $tema = ($_POST['tema'] ?? '') === 'acik' ? 'acik' : 'koyu';

        if (!$yonetici_mi) {
            $db->prepare("UPDATE kullanicilar SET tema=? WHERE id=?")->execute([$tema, $kullanici['id']]);
            $_SESSION['tema'] = $tema;
            if (isset($_POST['apartman_adi']) || isset($_POST['adres']) || isset($_POST['telefon'])) {
                flash('Apartman bilgileri yalnızca yönetici tarafından değiştirilebilir; tema tercihiniz güncellendi.', 'uyari');
            } else {
                flash('Tema tercihiniz güncellendi.');
            }
        } else {
            $apartman_adi = buyuk($_POST['apartman_adi'] ?? '');
            $adres        = buyuk($_POST['adres'] ?? '');
            $telefon      = trim($_POST['telefon'] ?? '');

            if (!$apartman_adi) {
                flash('Apartman adı zorunludur.', 'hata');
            } else {
                if (site_semasi_hazir_mi()) {
                    // Apartman bilgileri artık siteler tablosunda; tema ise
                    // kullanıcıya ait bir tercih olduğu için kullanicilar'da kalır.
                    $db->prepare("UPDATE siteler SET ad=?, adres=?, telefon=? WHERE id=?")
                       ->execute([$apartman_adi, $adres, $telefon, $kullanici['site_id']]);
                } else {
                    $db->prepare("UPDATE kullanicilar SET apartman_adi=?, adres=?, telefon=? WHERE id=?")
                       ->execute([$apartman_adi, $adres, $telefon, $kullanici['id']]);
                }
                $db->prepare("UPDATE kullanicilar SET tema=? WHERE id=?")->execute([$tema, $kullanici['id']]);
                $_SESSION['apartman_adi'] = $apartman_adi;
                $_SESSION['tema'] = $tema;
                flash('Apartman ve tema bilgileri güncellendi.');
            }
        }
    }

    // ── Blok ekle ────────────────────────────────────────────
    if ($islem === 'blok_ekle' && site_semasi_hazir_mi()) {
        if (!$yonetici_mi) {
            flash('Bu işlem için apartman yöneticisi yetkisi gereklidir.', 'hata');
        } else {
            $blok_adi = buyuk($_POST['blok_adi'] ?? '');
            if ($blok_adi === '') {
                flash('Blok adı zorunludur.', 'hata');
            } else {
                try {
                    $db->prepare("INSERT INTO bloklar (site_id, ad, sira) VALUES (?, ?, ?)")
                       ->execute([$kullanici['site_id'], $blok_adi,
                                  count(site_bloklari($kullanici['site_id'])) + 1]);
                    flash("\"$blok_adi\" bloğu eklendi.");
                } catch (Throwable $ex) {
                    flash('Bu blok adı zaten kullanılıyor.', 'hata');
                }
            }
        }
    }

    // ── Blok sil ─────────────────────────────────────────────
    if ($islem === 'blok_sil' && site_semasi_hazir_mi()) {
        if (!$yonetici_mi) {
            flash('Bu işlem için apartman yöneticisi yetkisi gereklidir.', 'hata');
        } elseif (count(site_bloklari($kullanici['site_id'])) <= 1) {
            flash('Apartmanın son bloğu silinemez.', 'hata');
        } else {
            $blok_id = (int)($_POST['blok_id'] ?? 0);
            // Sorguya site_id de eklenir: başka bir sitenin bloğu silinemesin.
            $db->prepare("DELETE FROM bloklar WHERE id=? AND site_id=?")
               ->execute([$blok_id, $kullanici['site_id']]);
            // Daireler silinmez; blok bağlantısı ON DELETE SET NULL ile boşalır.
            flash('Blok silindi. Bloğa bağlı daireler korundu.');
        }
    }

    // ── Yönetici / yetkili tayini ─────────────────────────────
    if ($islem === 'yetkili_ata' && site_semasi_hazir_mi()) {
        $yonlendir = '/ayarlar.php#yoneticiler';
        if (!$yonetici_mi) {
            flash('Bu işlem için apartman yöneticisi yetkisi gereklidir.', 'hata');
        } elseif (function_exists('hiz_limiti_gec') && !hiz_limiti_gec('yetkili_ata:' . $kullanici['id'], 20, 900)) {
            flash('Çok fazla yetkili ekleme denemesi yaptınız. Lütfen daha sonra tekrar deneyin.', 'hata');
        } else {
            $sonuc = site_yetkili_ata(
                (int)$kullanici['site_id'],
                (int)$kullanici['id'],
                trim($_POST['hedef_tanim'] ?? ''),
                trim($_POST['rol'] ?? 'yonetici')
            );
            flash($sonuc['mesaj'], $sonuc['ok'] ? 'basari' : 'hata');
        }
    }

    if ($islem === 'yetkili_rol_guncelle' && site_semasi_hazir_mi()) {
        $yonlendir = '/ayarlar.php#yoneticiler';
        if (!$yonetici_mi) {
            flash('Bu işlem için apartman yöneticisi yetkisi gereklidir.', 'hata');
        } else {
            $sonuc = site_yetkili_rol_guncelle(
                (int)$kullanici['site_id'],
                (int)$kullanici['id'],
                (int)($_POST['hedef_kullanici_id'] ?? 0),
                trim($_POST['yeni_rol'] ?? '')
            );
            flash($sonuc['mesaj'], $sonuc['ok'] ? 'basari' : 'hata');
        }
    }

    if ($islem === 'yetkili_kaldir' && site_semasi_hazir_mi()) {
        $yonlendir = '/ayarlar.php#yoneticiler';
        if (!$yonetici_mi) {
            flash('Bu işlem için apartman yöneticisi yetkisi gereklidir.', 'hata');
        } else {
            $hedef_kullanici_id = (int)($_POST['hedef_kullanici_id'] ?? 0);
            $sonuc = site_yetkili_kaldir(
                (int)$kullanici['site_id'],
                (int)$kullanici['id'],
                $hedef_kullanici_id
            );
            if ($sonuc['ok'] && $hedef_kullanici_id === (int)$kullanici['id']) {
                unset($_SESSION['aktif_site_id']);
            }
            flash($sonuc['mesaj'], $sonuc['ok'] ? 'basari' : 'hata');
        }
    }

    // ── E-posta adresi kaydet / değiştir ─────────────────────
    if ($islem === 'eposta_kaydet' && eposta_semasi_hazir_mi()) {
        $eposta = trim($_POST['eposta'] ?? '');
        if (!filter_var($eposta, FILTER_VALIDATE_EMAIL)) {
            flash('Geçerli bir e-posta adresi girin.', 'hata');
        } else {
            $es = $db->prepare("SELECT id FROM kullanicilar WHERE eposta = ? AND id <> ?");
            $es->execute([$eposta, $kullanici['id']]);
            if ($es->fetch()) {
                flash('Bu e-posta adresi başka bir hesapta kayıtlı.', 'hata');
            } else {
                // Adres değiştiğinde doğrulama sıfırlanır: yeni adresin
                // gerçekten kullanıcıya ait olduğu kanıtlanmadan şifre
                // sıfırlama bağlantısı oraya gönderilmemeli.
                $db->prepare("UPDATE kullanicilar SET eposta = ?, eposta_dogrulandi = 0 WHERE id = ?")
                   ->execute([$eposta, $kullanici['id']]);
                denetim_yaz('eposta_guncellendi', 'kullanici', $kullanici['id']);

                if (eposta_yapilandirildi_mi()) {
                    eposta_dogrulama_gonder($kullanici['id'], $eposta);
                    flash('E-posta kaydedildi. Doğrulama bağlantısı adresinize gönderildi.');
                } else {
                    flash('E-posta kaydedildi. (E-posta gönderimi yapılandırılmadığı için doğrulama iletisi gönderilemedi.)', 'uyari');
                }
            }
        }
    }

    // ── Doğrulama e-postasını tekrar gönder ──────────────────
    if ($islem === 'dogrulama_tekrar' && eposta_semasi_hazir_mi()) {
        $st = $db->prepare("SELECT eposta, eposta_dogrulandi FROM kullanicilar WHERE id = ?");
        $st->execute([$kullanici['id']]);
        $bilgi = $st->fetch();

        if (empty($bilgi['eposta'])) {
            flash('Önce bir e-posta adresi kaydedin.', 'hata');
        } elseif ((int)$bilgi['eposta_dogrulandi'] === 1) {
            flash('E-posta adresiniz zaten doğrulanmış.');
        } elseif (!eposta_yapilandirildi_mi()) {
            flash('E-posta gönderimi yapılandırılmamış.', 'hata');
        } elseif (!hiz_limiti_gec('eposta_dogrulama:' . $kullanici['id'], 3, 900)) {
            flash('Çok fazla istek gönderdiniz. Lütfen 15 dakika sonra tekrar deneyin.', 'hata');
        } else {
            eposta_dogrulama_gonder($kullanici['id'], $bilgi['eposta']);
            flash('Doğrulama bağlantısı tekrar gönderildi.');
        }
    }

    if ($islem === 'sifre_degistir') {
        $mevcut = $_POST['mevcut_sifre'] ?? '';
        $yeni   = $_POST['yeni_sifre'] ?? '';
        $yeni2  = $_POST['yeni_sifre2'] ?? '';
        $stmt = $db->prepare("SELECT sifre_hash FROM kullanicilar WHERE id=?");
        $stmt->execute([$kullanici['id']]);
        $row = $stmt->fetch();
        if (!password_verify($mevcut, $row['sifre_hash'])) { flash('Mevcut şifre yanlış.', 'hata'); }
        elseif (strlen($yeni) < 6) { flash('Yeni şifre en az 6 karakter olmalı.', 'hata'); }
        elseif ($yeni !== $yeni2) { flash('Yeni şifreler eşleşmiyor.', 'hata'); }
        else {
            $db->prepare("UPDATE kullanicilar SET sifre_hash=? WHERE id=?")->execute([password_hash($yeni, PASSWORD_DEFAULT), $kullanici['id']]);
            flash('Şifre başarıyla değiştirildi.');
        }
    }

    header('Location: ' . $yonlendir); exit;
}

$stmt = $db->prepare("SELECT * FROM kullanicilar WHERE id=?");
$stmt->execute([$kullanici['id']]);
$info = $stmt->fetch();

// Apartman bilgileri artık siteler tablosunda tutuluyor; formun bunları
// oradan okuması gerekiyor (tema ve e-posta kullanıcıya ait kalır).
if (site_semasi_hazir_mi()) {
    $ss = $db->prepare("SELECT ad, adres, telefon FROM siteler WHERE id=?");
    $ss->execute([$kullanici['site_id']]);
    if ($site_bilgi = $ss->fetch()) {
        $info['apartman_adi'] = $site_bilgi['ad'];
        $info['adres']        = $site_bilgi['adres'];
        $info['telefon']      = $site_bilgi['telefon'];
    }
    $bloklar          = site_bloklari($kullanici['site_id']);
    $sitelerim        = kullanici_siteleri((int)$kullanici['id']);
    $aktif_yetkililer = array_values(array_filter(
        site_yetkilileri((int)$kullanici['site_id']),
        static fn(array $y): bool => ($y['durum'] ?? '') === 'aktif'
    ));
    $yonetici_sayisi = 0;
    foreach ($aktif_yetkililer as $y) {
        if (($y['rol'] ?? '') === 'yonetici') {
            $yonetici_sayisi++;
        }
    }
} else {
    $bloklar          = [];
    $sitelerim        = [];
    $aktif_yetkililer = [];
    $yonetici_sayisi  = 0;
}

include 'includes/header.php';
?>

<div style="max-width:740px">
  <div class="card" style="margin-bottom:24px">
    <div class="card-header">
      <span>🏢 Apartman ve Görünüm Ayarları — <span class="badge badge-cat"><?= e_buyuk($info['apartman_adi']) ?></span></span>
    </div>
    <?php if (site_semasi_hazir_mi() && !$yonetici_mi): ?>
    <p class="muted" style="font-size:12.5px;line-height:1.6;margin:14px 0 0">
      Bu apartmandaki rolünüz: <strong><?= e(site_rol_etiketi((string)($kullanici['rol'] ?? ''))) ?></strong>.
      Apartman bilgileri yalnızca yönetici tarafından düzenlenebilir; tema tercihinizi kişisel olarak değiştirebilirsiniz.
    </p>
    <?php endif; ?>
    <form method="post" style="margin-top:16px">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="islem" value="apartman_guncelle">
      <div class="form-grid">
        <div class="form-group full-width">
          <label>Apartman Adı <?php if ($yonetici_mi): ?><span class="req">*</span><?php endif; ?></label>
          <input type="text" name="apartman_adi" class="input buyuk" value="<?= e($info['apartman_adi']) ?>"
                 <?= $yonetici_mi ? 'required' : 'disabled' ?>>
        </div>
        <div class="form-group full-width">
          <label>Adres</label>
          <input type="text" name="adres" class="input buyuk" value="<?= e($info['adres']) ?>"
                 placeholder="Mahalle, sokak, il..." <?= $yonetici_mi ? '' : 'disabled' ?>>
        </div>
        <div class="form-group">
          <label>Telefon</label>
          <input type="text" name="telefon" class="input" value="<?= e($info['telefon']) ?>"
                 placeholder="0212 000 00 00" <?= $yonetici_mi ? '' : 'disabled' ?>>
        </div>
        <div class="form-group">
          <label>Kullanıcı Adı (değiştirilemez)</label>
          <input type="text" class="input" value="<?= e($info['kullanici_adi']) ?>" disabled style="opacity:0.5">
        </div>

        <div class="form-group full-width" style="margin-top:10px;">
          <label>Tema Görünümü (Kişisel Hesap Tercihi)</label>
          <div style="display:flex; gap:12px; flex-wrap:wrap;">
            <label style="display:flex; align-items:center; gap:8px; cursor:pointer; padding:12px 18px; border:1px solid var(--border); border-radius:10px; background:var(--card-bg);">
                <input type="radio" name="tema" value="koyu" <?= ($info['tema'] ?? 'koyu') === 'koyu' ? 'checked' : '' ?>> 🌙 Koyu Tema
            </label>
            <label style="display:flex; align-items:center; gap:8px; cursor:pointer; padding:12px 18px; border:1px solid var(--border); border-radius:10px; background:var(--card-bg);">
                <input type="radio" name="tema" value="acik" <?= ($info['tema'] ?? 'koyu') === 'acik' ? 'checked' : '' ?>> ☀️ Açık Tema
            </label>
          </div>
        </div>

      </div>
      <div style="margin-top:16px">
        <button type="submit" class="btn btn-primary">💾 Kaydet</button>
      </div>
    </form>
  </div>

  <?php if (site_semasi_hazir_mi()): ?>
  <div class="card" id="apartmanlar" style="margin-bottom:24px">
    <div class="card-header">
      <span>🏘️ Yönettiğim Apartmanlar &amp; Yeni Apartman Ekle</span>
      <span class="badge badge-cat"><?= count($sitelerim) ?> apartman</span>
    </div>

    <div class="table-wrap" style="margin-top:14px;margin-bottom:18px">
      <table class="table" style="min-width:420px">
        <thead>
          <tr>
            <th>Apartman Adı</th>
            <th>Rol</th>
            <th>Durum / İşlem</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($sitelerim as $s): ?>
          <tr>
            <td>
              <strong><?= e_buyuk($s['ad']) ?></strong>
              <span class="muted" style="font-size:12px;margin-left:6px">
                (<?= ($s['tip'] ?? 'apartman') === 'site' ? 'Site' : 'Apartman' ?>)
              </span>
            </td>
            <td>
              <span class="badge badge-<?= $s['rol'] === 'yonetici' ? 'success' : ($s['rol'] === 'muhasebe' ? 'warning' : 'cat') ?>">
                <?= e(site_rol_etiketi((string)$s['rol'])) ?>
              </span>
            </td>
            <td>
              <?php if ((int)$s['id'] === (int)$kullanici['site_id']): ?>
                <span class="badge badge-success">✓ Aktif</span>
              <?php else: ?>
                <form method="post" action="/site_sec.php" style="display:inline">
                  <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                  <input type="hidden" name="site_id" value="<?= (int)$s['id'] ?>">
                  <input type="hidden" name="geri" value="/ayarlar.php">
                  <button type="submit" class="btn btn-sm btn-ghost">Geçiş Yap</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div id="yeni-apartman" style="border-top:1px solid var(--border);padding-top:16px">
      <div style="font-weight:700;font-size:14px;margin-bottom:6px">Yeni Apartman / Site Ekle</div>
      <p class="muted" style="font-size:13px;line-height:1.6;margin-bottom:14px">
        Yeni bir apartman eklediğinizde mevcut hesabınıza bağlanır, ayrı hesap açmanız gerekmez ve hesap verileri birbirine karışmaz.
      </p>
      <form method="post" action="/site_olustur.php">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="geri" value="/ayarlar.php">
        <div class="form-grid">
          <div class="form-group full-width">
            <label>Apartman / Site Adı <span class="req">*</span></label>
            <input type="text" name="apartman_adi" class="input buyuk" placeholder="örn: Güneş Apartmanı" required>
          </div>
          <div class="form-group">
            <label>Yapı Tipi</label>
            <select name="tip" class="input">
              <option value="apartman">Apartman</option>
              <option value="site">Site</option>
            </select>
          </div>
          <div class="form-group">
            <label>Toplam Daire</label>
            <input type="number" name="toplam_daire" class="input" value="10" min="1" max="200" required>
          </div>
          <div class="form-group">
            <label>Varsayılan Aidat (₺)</label>
            <input type="number" name="varsayilan_aidat" class="input" value="500" min="0" step="0.01">
          </div>
          <div class="form-group">
            <label>Telefon</label>
            <input type="text" name="telefon" class="input" placeholder="0212 000 00 00">
          </div>
          <div class="form-group full-width">
            <label>Adres</label>
            <input type="text" name="adres" class="input buyuk" placeholder="Mahalle, sokak, il...">
          </div>
        </div>
        <div style="margin-top:14px">
          <button type="submit" class="btn btn-primary">➕ Yeni Apartman Oluştur</button>
        </div>
      </form>
    </div>
  </div>

  <div class="card" id="yoneticiler" style="margin-bottom:24px">
    <div class="card-header">
      <span>👥 Apartman Yöneticileri / Yetkili Tayini</span>
      <span class="badge badge-cat"><?= count($aktif_yetkililer) ?> yetkili</span>
    </div>
    <p class="muted" style="font-size:13px;line-height:1.6;margin:14px 0">
      Aktif apartman: <strong><?= e_buyuk($info['apartman_adi']) ?></strong>. Bu apartmana erişebilen yöneticileri ve görevlileri buradan yönetebilirsiniz.
    </p>

    <div class="table-wrap" style="margin-bottom:16px">
      <table class="table" style="min-width:540px">
        <thead>
          <tr>
            <th>Kullanıcı</th>
            <th>E-posta</th>
            <th>Rol</th>
            <?php if ($yonetici_mi): ?><th>İşlem</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($aktif_yetkililer as $y):
            $kendi_mi        = (int)$y['kullanici_id'] === (int)$kullanici['id'];
            $son_yonetici_mi = ($y['rol'] === 'yonetici' && $yonetici_sayisi <= 1);
          ?>
          <tr>
            <td>
              <strong><?= e($y['kullanici_adi']) ?></strong>
              <?php if ($kendi_mi): ?>
                <span class="badge badge-cat" style="margin-left:4px">Siz</span>
              <?php endif; ?>
            </td>
            <td>
              <?php if (!empty($y['eposta'])): ?>
                <?= e($y['eposta']) ?>
              <?php else: ?>
                <span class="muted">—</span>
              <?php endif; ?>
            </td>
            <td>
              <span class="badge badge-<?= $y['rol'] === 'yonetici' ? 'success' : ($y['rol'] === 'muhasebe' ? 'warning' : 'cat') ?>">
                <?= e(site_rol_etiketi((string)$y['rol'])) ?>
              </span>
            </td>
            <?php if ($yonetici_mi): ?>
            <td>
              <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
                <form method="post" style="display:inline-flex;align-items:center;gap:6px">
                  <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                  <input type="hidden" name="islem" value="yetkili_rol_guncelle">
                  <input type="hidden" name="hedef_kullanici_id" value="<?= (int)$y['kullanici_id'] ?>">
                  <select name="yeni_rol" class="input input-sm" style="width:auto;min-width:118px"
                          <?= $son_yonetici_mi ? 'disabled title="Son yöneticinin rolü düşürülemez"' : '' ?>>
                    <?php foreach (SITE_ROLLERI as $r): ?>
                    <option value="<?= e($r) ?>" <?= $y['rol'] === $r ? 'selected' : '' ?>>
                      <?= e(site_rol_etiketi($r)) ?>
                    </option>
                    <?php endforeach; ?>
                  </select>
                  <?php if (!$son_yonetici_mi): ?>
                  <button type="submit" class="btn btn-sm btn-ghost">Kaydet</button>
                  <?php endif; ?>
                </form>

                <?php if ($son_yonetici_mi): ?>
                  <span class="muted" style="font-size:12px">Son yönetici</span>
                <?php else: ?>
                  <form method="post" style="display:inline">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="islem" value="yetkili_kaldir">
                    <input type="hidden" name="hedef_kullanici_id" value="<?= (int)$y['kullanici_id'] ?>">
                    <button type="submit" class="btn btn-sm btn-danger"
                            data-confirm="<?= $kendi_mi
                                ? 'Bu apartmandaki kendi yetkinizi kaldırmak istediğinize emin misiniz?'
                                : '&quot;' . e($y['kullanici_adi']) . '&quot; kullanıcısının bu apartmandaki erişimi kaldırılsın mı?' ?>">
                      ✕ Kaldır
                    </button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
            <?php endif; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($yonetici_mi): ?>
    <div style="border-top:1px solid var(--border);padding-top:16px">
      <div style="font-weight:700;font-size:14px;margin-bottom:6px">Yetkili / Yönetici Ata</div>
      <p class="muted" style="font-size:13px;line-height:1.6;margin-bottom:14px">
        Daha önce oluşturduğunuz başka bir hesabınızı veya yardımcı yöneticiyi kullanıcı adı ya da e-posta adresi ile bu apartmana ekleyebilirsiniz.
      </p>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="islem" value="yetkili_ata">
        <div class="form-grid">
          <div class="form-group">
            <label>Kullanıcı Adı veya E-posta <span class="req">*</span></label>
            <input type="text" name="hedef_tanim" class="input" placeholder="Kullanıcı adı veya e-posta" required>
          </div>
          <div class="form-group">
            <label>Yetki Rolü</label>
            <select name="rol" class="input">
              <option value="yonetici">Yönetici (Tam Yetki)</option>
              <option value="muhasebe">Muhasebe</option>
              <option value="denetci">Denetçi</option>
            </select>
          </div>
        </div>
        <div style="margin-top:14px">
          <button type="submit" class="btn btn-primary">➕ Yetkili Ekle</button>
        </div>
      </form>
    </div>
    <?php else: ?>
    <p class="muted" style="font-size:12.5px;margin:0">
      Yeni yetkili atama ve rol düzenleme işlemleri yalnızca apartman yöneticisi tarafından yapılabilir.
    </p>
    <?php endif; ?>
  </div>

  <div class="card" style="margin-bottom:24px">
    <div class="card-header">
      <span>🏗️ Bloklar</span>
      <span class="badge badge-cat"><?= count($bloklar) ?> blok</span>
    </div>
    <p style="font-size:13px;color:var(--muted);line-height:1.7;margin:14px 0">
      Siteniz birden fazla bloktan oluşuyorsa buradan tanımlayın; daireleri bloklara
      ayırarak rapor alabilirsiniz. Tek bloklu apartmanlarda değişiklik gerekmez.
    </p>

    <?php if ($bloklar): ?>
    <div class="table-wrap" style="margin-bottom:14px">
      <table class="table" style="min-width:360px">
        <thead><tr><th>Blok</th><th>Daire Sayısı</th><th>İşlem</th></tr></thead>
        <tbody>
        <?php foreach ($bloklar as $b):
          $bs = $db->prepare("SELECT COUNT(*) FROM daireler WHERE blok_id=? AND site_id=?");
          $bs->execute([$b['id'], $kullanici['site_id']]);
          $daire_adet = (int)$bs->fetchColumn();
        ?>
          <tr>
            <td><strong><?= e_buyuk($b['ad']) ?></strong></td>
            <td><?= $daire_adet ?></td>
            <td>
              <?php if (!$yonetici_mi): ?>
                <span class="muted" style="font-size:12px">Yönetici yetkisi gerekir</span>
              <?php elseif (count($bloklar) > 1): ?>
              <form method="post" style="display:inline">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="islem" value="blok_sil">
                <input type="hidden" name="blok_id" value="<?= (int)$b['id'] ?>">
                <button type="submit" class="btn btn-sm btn-danger"
                        data-confirm="&quot;<?= e($b['ad']) ?>&quot; bloğu silinsin mi? Daireler silinmez, yalnızca blok bağlantıları boşalır.">
                  ✕ Sil
                </button>
              </form>
              <?php else: ?>
                <span class="muted" style="font-size:12px">Son blok silinemez</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>

    <?php if ($yonetici_mi): ?>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="islem" value="blok_ekle">
      <div class="form-grid">
        <div class="form-group full-width">
          <label>Yeni Blok Adı</label>
          <input type="text" name="blok_adi" class="input buyuk" placeholder="örn: B Blok" required>
        </div>
      </div>
      <div style="margin-top:14px">
        <button type="submit" class="btn btn-primary">+ Blok Ekle</button>
      </div>
    </form>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if (eposta_semasi_hazir_mi()): ?>
  <?php
    $eposta_mevcut  = (string)($info['eposta'] ?? '');
    $eposta_onayli  = (int)($info['eposta_dogrulandi'] ?? 0) === 1;
  ?>
  <div class="card" style="margin-bottom:24px">
    <div class="card-header">
      <span>✉️ E-posta Adresi (Kişisel Hesap)</span>
      <?php if ($eposta_mevcut !== ''): ?>
        <span class="badge badge-<?= $eposta_onayli ? 'success' : 'warning' ?>">
          <?= $eposta_onayli ? '✓ Doğrulandı' : '⏳ Doğrulanmadı' ?>
        </span>
      <?php endif; ?>
    </div>

    <?php if (!eposta_yapilandirildi_mi()): ?>
      <div class="alert alert-error" style="margin:14px 0">
        ⚠ Sunucuda e-posta gönderimi yapılandırılmamış. Adres kaydedebilirsiniz ancak
        doğrulama ve şifre sıfırlama iletileri gönderilemez.
      </div>
    <?php elseif ($eposta_mevcut === ''): ?>
      <div class="alert alert-error" style="margin:14px 0">
        ⚠ Hesabınıza kayıtlı e-posta adresi yok. Şifrenizi unutursanız hesabınızı
        kurtarmanın bir yolu olmaz — lütfen bir adres ekleyin.
      </div>
    <?php elseif (!$eposta_onayli): ?>
      <div class="alert alert-error" style="margin:14px 0">
        ⚠ Adresiniz henüz doğrulanmadı. Şifre sıfırlama yalnızca <strong>doğrulanmış</strong>
        adrese gönderilir. Gelen kutunuzu (ve spam klasörünü) kontrol edin.
      </div>
    <?php endif; ?>

    <form method="post" style="margin-top:14px">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="islem" value="eposta_kaydet">
      <div class="form-grid">
        <div class="form-group full-width">
          <label>E-posta Adresi</label>
          <input type="email" name="eposta" class="input" value="<?= e($eposta_mevcut) ?>"
                 placeholder="ornek@mail.com" required>
        </div>
      </div>
      <div style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap">
        <button type="submit" class="btn btn-primary">💾 Kaydet</button>
      </div>
    </form>

    <?php if ($eposta_mevcut !== '' && !$eposta_onayli && eposta_yapilandirildi_mi()): ?>
    <form method="post" style="margin-top:10px">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="islem" value="dogrulama_tekrar">
      <button type="submit" class="btn btn-ghost btn-sm">↻ Doğrulama bağlantısını tekrar gönder</button>
    </form>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="card">
    <div class="card-header"><span>🔑 Şifre Değiştir (Kişisel Hesap)</span></div>
    <form method="post" style="margin-top:14px">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="islem" value="sifre_degistir">
      <div class="form-grid">
        <div class="form-group full-width">
          <label>Mevcut Şifre</label>
          <input type="password" name="mevcut_sifre" class="input" required placeholder="••••••••">
        </div>
        <div class="form-group">
          <label>Yeni Şifre</label>
          <input type="password" name="yeni_sifre" class="input" required minlength="6" placeholder="En az 6 karakter">
        </div>
        <div class="form-group">
          <label>Yeni Şifre Tekrar</label>
          <input type="password" name="yeni_sifre2" class="input" required placeholder="••••••••">
        </div>
      </div>
      <div style="margin-top:16px">
        <button type="submit" class="btn btn-primary">🔑 Şifreyi Değiştir</button>
      </div>
    </form>
  </div>
</div>

<?php include 'includes/footer.php'; ?>