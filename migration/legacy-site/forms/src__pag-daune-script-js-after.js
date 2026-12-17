
(function(){
  function q(sel, root){ return (root||document).querySelector(sel); }
  function qa(sel, root){ return Array.prototype.slice.call((root||document).querySelectorAll(sel)); }

  function setProgress(root, step){
    var fill = q('.pda2-progress-fill', root);
    var dots = qa('.pda2-step', root);
    var pct = step === 1 ? 33 : (step === 2 ? 66 : 100);
    if (fill) fill.style.width = pct + '%';
    dots.forEach(function(d, i){
      var s = i+1;
      d.classList.toggle('is-active', s === step);
      d.classList.toggle('is-done', s < step);
    });
  }

  function showStep(form, step){
    qa('.pda2-panel', form).forEach(function(p){
      p.classList.toggle('is-active', p.getAttribute('data-step') === String(step));
    });
    var card = form.closest('.pda2-card');
    if (card) setProgress(card, step);
    if (card) card.scrollIntoView({behavior:'smooth', block:'start'});
  }

  function toggleClaimFields(form){
    var sel = q('[data-pda2-claim-open]', form);
    var box = q('[data-pda2-claim-fields]', form);
    if (!sel || !box) return;
    box.style.display = (sel.value === 'Da') ? '' : 'none';
  }

  function validatePanel(panel){
    // validate only visible panel inputs
    var inputs = qa('input, select, textarea', panel).filter(function(el){ return !el.disabled; });
    for (var i=0;i<inputs.length;i++){
      var el = inputs[i];
      if (typeof el.checkValidity === 'function' && !el.checkValidity()){
        el.reportValidity && el.reportValidity();
        el.scrollIntoView && el.scrollIntoView({behavior:'smooth', block:'center'});
        return false;
      }
    }
    // custom: require at least 1 damage_area in step 2
    if (panel.getAttribute('data-step') === '2') {
      var any = qa('input[name="damage_area[]"]', panel).some(function(x){ return x.checked; });
      if (!any) {
        var title = q('.pda2-stitle', panel);
        if (title) {
          title.classList.add('pda2-shake');
          setTimeout(function(){ title.classList.remove('pda2-shake'); }, 500);
        }
        alert('Te rugăm să selectezi zona afectată.');
        return false;
      }
    }
    return true;
  }

  document.addEventListener('click', function(e){
    var btnNext = e.target.closest('.pda2-next');
    var btnPrev = e.target.closest('.pda2-prev');
    if (!btnNext && !btnPrev) return;

    var form = e.target.closest('form.pda2-form');
    if (!form) return;

    var active = q('.pda2-panel.is-active', form);
    var step = parseInt(active.getAttribute('data-step')||'1',10);

    if (btnNext){
      if (!validatePanel(active)) return;
      showStep(form, Math.min(3, step+1));
    } else if (btnPrev){
      showStep(form, Math.max(1, step-1));
    }
  });

  document.addEventListener('change', function(e){
    var input = e.target;

    if (input && input.matches('.pda2-file input[type="file"]')) {
      var nameSpan = q('.pda2-file-name', input.closest('.pda2-file'));
      if (!nameSpan) return;
      var files = input.files ? Array.prototype.slice.call(input.files) : [];
      if (!files.length) nameSpan.textContent = nameSpan.getAttribute('data-default') || 'Niciun fișier ales';
      else if (files.length === 1) nameSpan.textContent = files[0].name;
      else nameSpan.textContent = files.length + ' fișiere selectate';
    }

    if (input && input.matches('[data-pda2-claim-open]')) {
      toggleClaimFields(input.closest('form'));
    }
  });

  document.addEventListener('submit', function(e){
    var form = e.target;
    if (!form || !form.matches('.pda2-form')) return;

    // validate last step too
    var active = q('.pda2-panel.is-active', form);
    if (active && !validatePanel(active)) {
      e.preventDefault();
      return;
    }

    // show spinner
    var btn = q('.pda2-submit', form);
    if (btn) {
      btn.classList.add('is-loading');
      btn.disabled = true;
    }
  }, true);

  document.addEventListener('DOMContentLoaded', function(){
    qa('.pda2-form').forEach(function(f){
      showStep(f, 1);
      toggleClaimFields(f);
    });
  });
})();
//# sourceURL=pag-daune-script-js-after
