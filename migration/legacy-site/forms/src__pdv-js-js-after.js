
(function(){
  function setFileName(input){
    var wrap = input.closest('.pdv-file');
    var nameSpan = wrap ? wrap.querySelector('.pdv-file-name') : null;
    if (!nameSpan) return;
    var files = input.files ? Array.prototype.slice.call(input.files) : [];
    if (!files.length) nameSpan.textContent = nameSpan.getAttribute('data-default') || 'Niciun fișier ales';
    else if (files.length === 1) nameSpan.textContent = files[0].name;
    else nameSpan.textContent = files.length + ' fișiere selectate';
  }

  function normalizePlateCandidate(str){
    str = (str || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
    if(str.length < 5 || str.length > 10) return '';
    return str;
  }

  function extractVin(text){
    var cleaned = (text || '').toUpperCase().replace(/[^A-Z0-9]/g, ' ');
    var parts = cleaned.split(/\s+/);
    for(var i=0;i<parts.length;i++){
      var s = parts[i];
      if(s.length === 17 && /^[A-HJ-NPR-Z0-9]{17}$/.test(s)){
        return s;
      }
    }
    return '';
  }

  function extractPlate(text){
    var raw = (text || '').toUpperCase();
    var compact = raw.replace(/[^A-Z0-9]/g, ' ');
    var parts = compact.split(/\s+/).filter(Boolean);
    for(var i=0;i<parts.length;i++){
      for(var j=i;j<Math.min(i+3, parts.length);j++){
        var candidate = parts.slice(i, j+1).join('');
        candidate = normalizePlateCandidate(candidate);
        if(/^[A-Z]{1,2}[0-9]{2,3}[A-Z]{3}$/.test(candidate)){
          return candidate;
        }
      }
    }
    return '';
  }

  async function runOCR(file){
    var status = document.querySelector('[data-ocr-status]');
    var plateInput = document.querySelector('[data-ocr-plate]');
    var vinInput = document.querySelector('[data-ocr-vin]');
    if(!status || !file) return;

    var name = (file.name || '').toLowerCase();
    if(name.endsWith('.pdf')){
      status.textContent = 'Fișier PDF detectat. OCR-ul automat în browser este limitat pentru PDF. Completează manual câmpurile sau încarcă o poză clară.';
      return;
    }

    if(typeof Tesseract === 'undefined'){
      status.textContent = 'OCR indisponibil momentan. Completează manual câmpurile.';
      return;
    }

    status.textContent = 'Se analizează documentul…';
    try{
      const result = await Tesseract.recognize(file, 'eng', {
        logger: function(m){
          if(m && m.status === 'recognizing text' && typeof m.progress === 'number'){
            status.textContent = 'OCR în curs… ' + Math.round(m.progress * 100) + '%';
          }
        }
      });

      var text = (result && result.data && result.data.text) ? result.data.text : '';
      var vin = extractVin(text);
      var plate = extractPlate(text);

      if(plate && plateInput && !plateInput.value){ plateInput.value = plate; }
      if(vin && vinInput && !vinInput.value){ vinInput.value = vin; }

      if(plate || vin){
        status.textContent = 'OCR finalizat. Verifică datele extrase înainte de trimitere.';
      } else {
        status.textContent = 'OCR finalizat, dar nu am putut identifica sigur nr. de înmatriculare sau VIN. Completează manual.';
      }
    } catch(e){
      status.textContent = 'OCR a eșuat. Imaginea poate fi neclară. Completează manual câmpurile.';
    }
  }

  document.addEventListener('change', function(e){
    var input = e.target;
    if (input && input.matches('.pdv-file input[type="file"]')) { setFileName(input); }
    if (input && input.matches('[data-ocr-doc]')) {
      var file = input.files && input.files[0] ? input.files[0] : null;
      if(file) runOCR(file);
    }
  });
})();
//# sourceURL=pdv-js-js-after
