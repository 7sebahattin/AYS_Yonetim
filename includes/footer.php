  </div><!-- .page-content -->
</div><!-- .main-wrap -->

<?php if (function_exists('site_semasi_hazir_mi') && site_semasi_hazir_mi() && !empty($kullanici)): ?>
<?php
$modal_geri_sayfa = isset($aktif_sayfa) ? '/' . $aktif_sayfa : '/' . basename($_SERVER['PHP_SELF']);
?>
<div class="yeni-site-modal-overlay" id="yeniSiteModal" role="dialog" aria-modal="true" aria-labelledby="yeniSiteModalBaslik" hidden>
  <div class="yeni-site-modal">
    <div class="modal-header">
      <h3 id="yeniSiteModalBaslik">🏢 Yeni Apartman Ekle</h3>
      <button type="button" class="modal-close" data-close-yeni-site-modal aria-label="Kapat">✕</button>
    </div>
    <form method="post" action="/site_olustur.php">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="geri" value="<?= e($modal_geri_sayfa) ?>">
      <div class="form-grid">
        <div class="form-group full-width">
          <label for="yeniSiteAd">Apartman / Site Adı <span class="req">*</span></label>
          <input type="text" id="yeniSiteAd" name="apartman_adi" class="input buyuk" required maxlength="150" placeholder="Örn: GÜNEŞ APARTMANI">
        </div>
        <div class="form-group">
          <label for="yeniSiteTip">Yapı Tipi</label>
          <select id="yeniSiteTip" name="tip" class="input">
            <option value="apartman">Apartman</option>
            <option value="site">Site</option>
          </select>
        </div>
        <div class="form-group">
          <label for="yeniSiteDaire">Toplam Daire</label>
          <input type="number" id="yeniSiteDaire" name="toplam_daire" class="input" min="1" max="200" value="10" required>
        </div>
        <div class="form-group full-width">
          <label for="yeniSiteAidat">Varsayılan Aidat (₺)</label>
          <input type="number" id="yeniSiteAidat" name="varsayilan_aidat" class="input" step="0.01" min="0" value="500" required>
        </div>
        <div class="form-group full-width">
          <label for="yeniSiteAdres">Adres</label>
          <input type="text" id="yeniSiteAdres" name="adres" class="input" maxlength="255" placeholder="İsteğe bağlı">
        </div>
        <div class="form-group full-width">
          <label for="yeniSiteTelefon">Telefon</label>
          <input type="text" id="yeniSiteTelefon" name="telefon" class="input" maxlength="30" placeholder="İsteğe bağlı">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" data-close-yeni-site-modal>İptal</button>
        <button type="submit" class="btn btn-primary" style="flex:1">➕ Apartmanı Oluştur</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
/* ── Bottom Nav More Panel ─────────────────────────────── */
function toggleMorePanel(){
  var p=document.getElementById('bnav-more-panel');
  p.classList.contains('open') ? closeMorePanel() : openMorePanel();
}
function openMorePanel(){
  document.getElementById('bnav-more-panel').classList.add('open');
  document.getElementById('bnav-overlay').classList.add('open');
  document.body.style.overflow='hidden';
}
function closeMorePanel(){
  document.getElementById('bnav-more-panel').classList.remove('open');
  document.getElementById('bnav-overlay').classList.remove('open');
  document.body.style.overflow='';
}

/* ── Apartman Değiştirici ve Hızlı Apartman Ekle Modalı ──── */
(function(){
  var toggles=document.querySelectorAll('[data-site-switcher-toggle]');
  var modal=document.getElementById('yeniSiteModal');

  function closeAllSwitchers(){
    toggles.forEach(function(btn){
      var id=btn.getAttribute('aria-controls');
      var menu=id ? document.getElementById(id) : null;
      btn.setAttribute('aria-expanded','false');
      if(menu) menu.hidden=true;
    });
  }

  toggles.forEach(function(btn){
    btn.addEventListener('click',function(e){
      e.stopPropagation();
      var id=btn.getAttribute('aria-controls');
      var menu=id ? document.getElementById(id) : null;
      if(!menu) return;
      var acik=menu.hidden;
      closeAllSwitchers();
      if(acik){
        menu.hidden=false;
        btn.setAttribute('aria-expanded','true');
      }
    });
  });

  document.querySelectorAll('.site-switcher-menu').forEach(function(menu){
    menu.addEventListener('click',function(e){
      e.stopPropagation();
    });
  });

  document.addEventListener('click',function(){
    closeAllSwitchers();
  });

  function openYeniSiteModal(){
    closeAllSwitchers();
    if(!modal) return;
    modal.hidden=false;
    document.body.style.overflow='hidden';
    var adInput=document.getElementById('yeniSiteAd');
    if(adInput){
      setTimeout(function(){adInput.focus();},40);
    }
  }

  function closeYeniSiteModal(){
    if(!modal || modal.hidden) return;
    modal.hidden=true;
    document.body.style.overflow='';
  }

  document.querySelectorAll('[data-open-yeni-site-modal]').forEach(function(btn){
    btn.addEventListener('click',function(e){
      e.preventDefault();
      e.stopPropagation();
      openYeniSiteModal();
    });
  });

  document.querySelectorAll('[data-close-yeni-site-modal]').forEach(function(btn){
    btn.addEventListener('click',function(){
      closeYeniSiteModal();
    });
  });

  if(modal){
    modal.addEventListener('click',function(e){
      if(e.target===modal) closeYeniSiteModal();
    });
  }

  document.addEventListener('keydown',function(e){
    if(e.key==='Escape'){
      closeAllSwitchers();
      closeYeniSiteModal();
    }
  });
})();

/* ── Flash: otomatik kapat ─────────────────────────────── */
document.querySelectorAll('.flash').forEach(function(el){
  setTimeout(function(){
    el.style.transition='opacity .5s,transform .5s';
    el.style.opacity='0';el.style.transform='translateY(-8px)';
    setTimeout(function(){el.remove();},500);
  },3500);
});

/* ── Silme onay ─────────────────────────────────────────── */
document.querySelectorAll('[data-confirm]').forEach(function(b){
  b.addEventListener('click',function(e){
    if(!confirm(this.dataset.confirm||'Emin misiniz?'))e.preventDefault();
  });
});

/* ── Prevent accidental form double-submit ─────────────── */
document.querySelectorAll('form').forEach(function(f){
  f.addEventListener('submit',function(){
    var b=f.querySelector('button[type=submit]');
    if(b){setTimeout(function(){b.disabled=true;b.style.opacity='.6';},10);}
  });
});
</script>

<?php
if (isset($kullanici) && is_array($kullanici) && function_exists('gosterilecek_duyurular')):
    $modal_duyurular = gosterilecek_duyurular((int)$kullanici['id'], (int)($kullanici['site_id'] ?? 0));
    if (!empty($modal_duyurular)):
        $duyuru_json = json_encode($modal_duyurular, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $duyuru_csrf_json = json_encode(csrf_token(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<div class="duyuru-modal-overlay open" id="duyuruModal" role="dialog" aria-modal="true" aria-labelledby="duyuruModalBaslik">
  <div class="duyuru-modal duyuru-tip-bilgi" id="duyuruModalKart">
    <div class="duyuru-modal-head">
      <div class="duyuru-modal-head-meta">
        <span class="duyuru-tip-badge" id="duyuruModalTipBadge"></span>
        <span class="duyuru-modal-sayac" id="duyuruModalSayac"<?= count($modal_duyurular) <= 1 ? ' hidden' : '' ?>></span>
      </div>
      <button type="button" class="duyuru-modal-close" id="duyuruModalCarpiBtn" aria-label="Kapat">&times;</button>
    </div>
    <h3 id="duyuruModalBaslik" class="duyuru-modal-title"></h3>
    <div id="duyuruModalMesaj" class="duyuru-modal-body"></div>
    <div class="duyuru-modal-footer">
      <label class="duyuru-modal-check">
        <input type="checkbox" id="duyuruBirDahaGosterme">
        <span>Bir daha gösterme</span>
      </label>
      <button type="button" class="btn btn-primary" id="duyuruKapatBtn">Kapat</button>
    </div>
  </div>
</div>
<script>
(function(){
  var duyurular = <?= $duyuru_json ?>;
  var csrfToken = <?= $duyuru_csrf_json ?>;
  var overlay = document.getElementById('duyuruModal');
  if (!overlay || !Array.isArray(duyurular) || duyurular.length === 0) {
    if (overlay) overlay.remove();
    return;
  }

  var kart = document.getElementById('duyuruModalKart');
  var tipBadge = document.getElementById('duyuruModalTipBadge');
  var sayac = document.getElementById('duyuruModalSayac');
  var baslikEl = document.getElementById('duyuruModalBaslik');
  var mesajEl = document.getElementById('duyuruModalMesaj');
  var checkbox = document.getElementById('duyuruBirDahaGosterme');
  var kapatBtn = document.getElementById('duyuruKapatBtn');
  var carpiBtn = document.getElementById('duyuruModalCarpiBtn');

  var index = 0;
  var oncekiOverflow = document.body.style.overflow;
  document.body.style.overflow = 'hidden';

  var tipEtiketleri = {
    bakim: '🔧 Bakım Duyurusu',
    uyari: '⚠️ Önemli Uyarı',
    bilgi: '📢 Duyuru'
  };

  function goster(i) {
    var d = duyurular[i];
    if (!d) return;
    var tip = (d.tip === 'bakim' || d.tip === 'uyari') ? d.tip : 'bilgi';
    kart.className = 'duyuru-modal duyuru-tip-' + tip;
    tipBadge.textContent = tipEtiketleri[tip];
    if (duyurular.length > 1) {
      sayac.textContent = (i + 1) + ' / ' + duyurular.length;
      sayac.hidden = false;
    } else {
      sayac.hidden = true;
    }
    baslikEl.textContent = d.baslik != null ? String(d.baslik) : '';
    mesajEl.textContent = d.mesaj != null ? String(d.mesaj) : '';
    mesajEl.scrollTop = 0;
    checkbox.checked = false;
  }

  function kapatVeIlerle() {
    var current = duyurular[index];
    if (current && current.id != null) {
      var checked = checkbox.checked;
      try {
        fetch('/duyuru_kapat.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
          body: new URLSearchParams({
            csrf_token: csrfToken || '',
            duyuru_id: String(current.id),
            bir_daha_gosterme: checked ? '1' : '0'
          }).toString()
        }).catch(function(){});
      } catch (err) {}
    }

    index += 1;
    if (index < duyurular.length) {
      goster(index);
    } else {
      document.removeEventListener('keydown', onKeyDown);
      document.body.style.overflow = oncekiOverflow;
      overlay.remove();
    }
  }

  function onKeyDown(e) {
    if (e.key === 'Escape') {
      e.preventDefault();
      kapatVeIlerle();
    }
  }

  kapatBtn.addEventListener('click', kapatVeIlerle);
  carpiBtn.addEventListener('click', kapatVeIlerle);
  document.addEventListener('keydown', onKeyDown);

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function(){ goster(0); });
  } else {
    goster(0);
  }
})();
</script>
<?php
    endif;
endif;
?>
</body>
</html>
