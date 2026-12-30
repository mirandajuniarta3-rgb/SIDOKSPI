document.addEventListener('DOMContentLoaded', function () {
    const fileInput = document.getElementById('document-file');
    const dropzone = document.getElementById('file-dropzone');
    const selectedFile = document.getElementById('selected-file');
    const selectedFileName = document.getElementById('selected-file-name');
    const selectedFileSize = document.getElementById('selected-file-size');
    const removeFileButton = document.getElementById('remove-selected-file');
    const openScannerButton = document.getElementById('open-scanner');

    if (!fileInput) return;
    // Keep the selected file INSIDE the same drop target, including replacement.
    if(dropzone && selectedFile) {
        dropzone.append(selectedFile);
        selectedFile.setAttribute('aria-live','polite');
        const label = dropzone.querySelector('label[for="document-file"]');
        if(label) {
            const hint=document.createElement('small'); hint.className='sid-upload-hint';
            hint.textContent='Atau tarik dan lepas file ke kotak ini';
            label.insertAdjacentElement('afterend',hint);
        }
    }

    const maxSizeMB = Number(fileInput.dataset.maxSize || 20);
    const maxSizeBytes = maxSizeMB * 1024 * 1024;

    let scannedPages = [];
    const titleInput = fileInput.form?.querySelector('[name="judul"]') || document.getElementById('judul');
    let generatedScan = null;
    let manualScanName = false;
    let renameControls = null;

    // Preserve readable names but remove path separators, control characters and
    // other characters that Windows cannot use in a filename.
    function pdfFilename(value) {
        let stem = String(value || '').normalize('NFC')
            .replace(/\.pdf\s*$/i, '')
            .replace(/[<>:"/\\|?*\u0000-\u001f\u007f]/g, '-')
            .replace(/\s+/g, ' ').trim().replace(/^[. ]+|[. ]+$/g, '');
        stem = Array.from(stem).slice(0, 180).join('').replace(/[. ]+$/g, '');
        if (!stem) stem = 'Hasil Scan';
        if (/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i.test(stem)) stem = 'Dokumen - ' + stem;
        return stem + '.pdf';
    }
    function currentScan() {
        return generatedScan && fileInput.files?.[0] === generatedScan ? generatedScan : null;
    }
    function setScanFilename(value) {
        const original = currentScan();
        if (!original) return;
        const name = pdfFilename(value);
        if (original.name !== name) {
            const renamed = new File([original], name, {type:'application/pdf', lastModified:original.lastModified});
            const transfer = new DataTransfer();
            transfer.items.add(renamed); fileInput.files = transfer.files;
            generatedScan = fileInput.files[0];
        }
        showSelectedFile(generatedScan);
    }
    function clearGeneratedScan() {
        generatedScan = null;
        manualScanName = false;
        if (renameControls) {
            renameControls.hidden = true;
            renameControls.querySelector('.sid-rename-form').hidden = true;
        }
    }
    function updateRenameControls(file) {
        if (!renameControls) return;
        renameControls.hidden = !file || !currentScan();
        renameControls.querySelector('.sid-name-source').textContent = manualScanName ? 'Nama manual' : 'Mengikuti judul';
        renameControls.querySelector('.sid-rename-auto').hidden = !manualScanName;
    }
    if (selectedFile) {
        renameControls = document.createElement('div');
        renameControls.className = 'sid-scan-rename';
        renameControls.hidden = true;
        renameControls.innerHTML = '<div class="sid-rename-actions"><span class="sid-name-source"></span><button type="button" class="sid-rename-open">Ubah nama</button><button type="button" class="sid-rename-auto">Ikuti judul</button></div><div class="sid-rename-form" hidden><label for="sid-scan-filename">Nama PDF</label><div class="sid-filename-field"><input id="sid-scan-filename" type="text" maxlength="180" autocomplete="off"><span>.pdf</span></div><div class="sid-rename-buttons"><button type="button" class="sid-rename-cancel">Batal</button><button type="button" class="sid-rename-save">Simpan nama</button></div></div>';
        selectedFile.append(renameControls);
        const editor=renameControls.querySelector('.sid-rename-form');
        const input=renameControls.querySelector('#sid-scan-filename');
        const toggleEditor=(open)=>{
            editor.hidden=!open;
            if(open){ input.value=currentScan()?.name.replace(/\.pdf$/i,'') || '';input.focus();input.select(); }
        };
        const saveName=()=>{
            if(!currentScan())return;
            manualScanName=true;setScanFilename(input.value);toggleEditor(false);
        };
        renameControls.querySelector('.sid-rename-open').onclick=()=>toggleEditor(editor.hidden);
        renameControls.querySelector('.sid-rename-cancel').onclick=()=>toggleEditor(false);
        renameControls.querySelector('.sid-rename-save').onclick=saveName;
        renameControls.querySelector('.sid-rename-auto').onclick=()=>{
            if(!currentScan())return;
            manualScanName=false;setScanFilename(titleInput?.value);toggleEditor(false);
        };
        input.addEventListener('keydown',e=>{
            if(e.key==='Enter'){e.preventDefault();saveName();}
            if(e.key==='Escape'){e.preventDefault();toggleEditor(false);}
        });
    }
    titleInput?.addEventListener('input',()=>{
        if(currentScan()&&!manualScanName) setScanFilename(titleInput.value);
    });
    // Also catch autofill/programmatic metadata just before the normal form submission.
    fileInput.form?.addEventListener('submit',()=>{
        if(currentScan()&&!manualScanName) setScanFilename(titleInput?.value);
    },true);

    // ==========================================
    // INFORMASI BERKAS
    // ==========================================

    function formatFileSize(bytes) {
        if (bytes < 1024 * 1024) {
            return (bytes / 1024).toFixed(1) + ' KB';
        }

        return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
    }

    function showMessage(message, type = 'error') {
        const oldMessage = document.getElementById('upload-file-message');

        if (oldMessage) oldMessage.remove();

        const element = document.createElement('div');
        element.id = 'upload-file-message';
        element.textContent = message;

        element.style.padding = '10px 14px';
        element.style.marginTop = '10px';
        element.style.borderRadius = '8px';
        element.style.fontSize = '13px';
        element.style.background = type === 'success'
            ? '#dcfce7'
            : '#fee2e2';

        element.style.color = type === 'success'
            ? '#166534'
            : '#991b1b';

        if (dropzone) {
            dropzone.appendChild(element);
        }
    }

    function showSelectedFile(file) {
        updateRenameControls(file);
        if (!file) {
            if (selectedFile) selectedFile.hidden = true;
            if(dropzone) dropzone.classList.remove('sid-has-file');
            return;
        }

        if (selectedFileName) {
            selectedFileName.textContent = file.name;
        }

        if (selectedFileSize) {
            selectedFileSize.textContent = formatFileSize(file.size);
        }

        if (selectedFile) {
            selectedFile.hidden = false;
            if(dropzone) dropzone.classList.add('sid-has-file');
        }
    }

    function validateFile(file) {
        if (!file) return false;

        const allowed=(fileInput.accept||'').split(',').map(x=>x.trim().toLowerCase()).filter(Boolean);
        if(allowed.length && !allowed.some(x=>x.startsWith('.') ? file.name.toLowerCase().endsWith(x) : x.endsWith('/*') ? file.type.startsWith(x.slice(0,-1)) : file.type===x)) {
            showMessage('Format file tidak didukung. Pilih '+allowed.join(', ')+'.');return false;
        }
        if (file.size > maxSizeBytes) {
            showMessage(
                'Ukuran berkas melebihi batas maksimal ' +
                maxSizeMB + ' MB.'
            );

            return false;
        }

        return true;
    }

    fileInput.addEventListener('change', function () {
        const file = this.files?.[0];
        if (!file || file !== generatedScan) clearGeneratedScan();

        if (!file) {showSelectedFile(null);return;}

        if (!validateFile(file)) {
            this.value = '';
            clearGeneratedScan();

            showSelectedFile(null);

            return;
        }

        document.getElementById('upload-file-message')?.remove();
        showSelectedFile(file);
    });

    if (removeFileButton) {
        removeFileButton.addEventListener('click', function (event) {
            event.preventDefault();

            fileInput.value = '';
            clearGeneratedScan();

            showSelectedFile(null);
            document.getElementById('upload-file-message')?.remove();
        });
    }

    // ==========================================
    // DRAG AND DROP
    // ==========================================

    if (dropzone) {
        ['dragenter', 'dragover'].forEach(function (eventName) {
            dropzone.addEventListener(eventName, function (event) {
                event.preventDefault();
                event.stopPropagation();

                if(Array.from(event.dataTransfer?.types||[]).includes('Files')) {
                    event.dataTransfer.dropEffect='copy';
                    dropzone.classList.add('drag-over');
                }
            });
        });

        ['dragleave', 'drop'].forEach(function (eventName) {
            dropzone.addEventListener(eventName, function (event) {
                event.preventDefault();
                event.stopPropagation();

                if(eventName==='dragleave' && dropzone.contains(event.relatedTarget)) return;
                dropzone.classList.remove('drag-over');
            });
        });

        dropzone.addEventListener('drop', function (event) {
            const files = event.dataTransfer?.files;
            if(files?.length>1){showMessage('Pilih satu file saja.');return;}
            const file = files?.[0];

            if (!file || !validateFile(file)) return;

            const transfer = new DataTransfer();
            transfer.items.add(file);

            fileInput.files = transfer.files;

            fileInput.dispatchEvent(
                new Event('change', { bubbles: true })
            );
        });
    }

    if (!openScannerButton) return;

    const dialog = document.createElement('dialog');
    dialog.className = 'sid-scan-dialog';
    dialog.setAttribute('aria-labelledby', 'sid-scan-title');
    const icons = {
        scan:'<path d="M4 4h4M4 4v4M20 4h-4M20 4v4M4 20h4M4 20v-4M20 20h-4M20 20v-4M4 12h16"/>',
        refresh:'<path d="M20 11a8 8 0 1 0-2 6M20 4v7h-7"/>',
        grip:'<path d="M9 5h.01M15 5h.01M9 12h.01M15 12h.01M9 19h.01M15 19h.01" stroke-width="3"/>',
        rotate:'<path d="M3 12a9 9 0 1 1 3 7M3 5v7h7"/>',
        trash:'<path d="M3 6h18M8 6V3h8v3M6 6l1 15h10l1-15M10 10v7M14 10v7"/>',
        expand:'<path d="M8 3H3v5M16 3h5v5M3 16v5h5M21 16v5h-5"/>',
        shrink:'<path d="M3 8h5V3M21 8h-5V3M8 21v-5H3M16 21v-5h5"/>',
        minus:'<path d="M5 12h14"/>',plus:'<path d="M5 12h14M12 5v14"/>',
        alert:'<circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 17h.01"/>',
        check:'<path d="m5 12 4 4 10-10"/>', close:'<path d="m6 6 12 12M18 6 6 18"/>'
    };
    const icon = name => '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + icons[name] + '</svg>';
    const tool = (id,name,label) => '<button type="button" id="sid-'+id+'" class="sid-icon-btn" title="'+label+'" aria-label="'+label+'">'+icon(name)+'</button>';
    dialog.innerHTML = `
      <header class="sid-scan-header">
        <div class="sid-heading"><span class="sid-header-icon" aria-hidden="true">${icon('scan')}</span><div><h2 id="sid-scan-title">Scan Berkas</h2><p>Pengaturan pemindaian dan pratinjau dokumen</p></div></div>
        <span id="sid-connection" class="sid-connection">Belum diperiksa</span>
      </header>
      <div class="sid-workspace">
        <aside class="sid-scan-controls" aria-label="Pengaturan scanner">
          <div class="sid-section-heading"><h3>Perangkat & pengaturan</h3>${tool('connect','refresh','Deteksi ulang perangkat')}</div>
          <div class="sid-field"><label for="sid-device">Scanner</label><select id="sid-device" disabled><option value="">Belum terhubung</option></select></div>
          <div class="sid-field"><label for="sid-mode">Jenis dokumen</label><select id="sid-mode"><option value="single">Satu sisi</option><option value="duplex">Bolak-balik manual</option><option value="book">Buku / halaman terpisah</option></select><small id="sid-mode-hint"></small></div>
          <div class="sid-settings-grid">
            <div class="sid-field"><label for="sid-dpi">Resolusi</label><select id="sid-dpi" disabled><option value="">Memeriksa…</option></select></div>
            <div class="sid-field"><label for="sid-color">Mode warna</label><select id="sid-color" disabled><option value="">Default driver</option></select></div>
          </div>
          <div class="sid-field"><label for="sid-paper">Ukuran kertas</label><select id="sid-paper" disabled><option value="">Ikuti scanner (default)</option></select><small id="sid-paper-hint"></small></div>
          <details class="sid-advanced"><summary>Pengaturan lanjutan</summary>
            <div class="sid-field sid-tuning-field"><div class="sid-tuning-heading"><label for="sid-brightness">Kecerahan</label><input id="sid-brightness-value" type="number" aria-label="Nilai kecerahan" inputmode="numeric" disabled></div><input id="sid-brightness" type="range" disabled></div>
            <div class="sid-field sid-tuning-field"><div class="sid-tuning-heading"><label for="sid-contrast">Kontras</label><input id="sid-contrast-value" type="number" aria-label="Nilai kontras" inputmode="numeric" disabled></div><input id="sid-contrast" type="range" disabled></div>
            <div class="sid-field"><label for="sid-deskew">Pelurusan otomatis</label><select id="sid-deskew" disabled><option value="">Default driver</option></select></div>
            <button type="button" id="sid-reset-advanced" class="sid-reset-advanced" disabled>↻ Kembalikan ke Default</button>
          </details>
        </aside>
        <section class="sid-preview" aria-label="Pratinjau hasil scan">
          <div class="sid-preview-header"><h3>Pratinjau dokumen</h3><div class="sid-preview-actions"><span id="sid-count">0 halaman</span>${tool('zoom-out','minus','Perkecil')}${tool('zoom-in','plus','Perbesar')}${tool('fullscreen','expand','Layar penuh preview')}</div></div>
          <div class="sid-preview-body">
            <nav id="sid-pages" aria-label="Halaman hasil scan; seret untuk mengurutkan atau tekan Alt dan panah atas/bawah" hidden></nav>
            <div class="sid-preview-stage">
              <div class="sid-preview-main"><img id="sid-image" alt="Pratinjau halaman" hidden>
                <div id="sid-empty"><span class="sid-empty-icon" aria-hidden="true">${icon('scan')}</span><strong>Belum ada halaman</strong><p>Atur scanner dan klik Scan untuk memulai.</p></div>
              </div>
              <div id="sid-preview-status" class="sid-preview-status" data-tone="progress" hidden>
                <div class="sid-status-card">
                  <span id="sid-status-symbol" class="sid-status-symbol" aria-hidden="true"></span>
                  <div class="sid-status-copy" role="status" aria-live="polite" aria-atomic="true">
                    <strong id="sid-status-title"></strong>
                    <p id="sid-message"></p>
                  </div>
                  <div id="sid-status-actions" class="sid-status-actions" hidden>
                    <button type="button" id="sid-install-bridge" hidden>Instal Scanner Bridge</button>
                     <button type="button" id="sid-status-dismiss">Kembali ke preview</button>
                    <button type="button" id="sid-status-retry" hidden>${icon('refresh')} Deteksi ulang</button>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <div class="sid-tools" hidden><div class="sid-page-info"><span id="sid-page-label"></span><small id="sid-order-hint">Seret thumbnail untuk mengurutkan</small></div><div class="sid-page-actions">${tool('rotate','rotate','Putar halaman 90°')}${tool('remove','trash','Hapus halaman')}</div></div>
        </section>
      </div>
      <footer class="sid-scan-footer"><button type="button" id="sid-cancel">${icon('close')} Batalkan</button><div class="sid-footer-right"><button type="button" id="sid-scan" disabled>${icon('scan')}<span id="sid-scan-label">Scan halaman pertama</span></button><button type="button" id="sid-finish" disabled>${icon('check')} Selesai</button></div></footer>
      <dialog class="sid-confirm" id="sid-confirm" aria-labelledby="sid-confirm-title"><h3 id="sid-confirm-title"></h3><p id="sid-confirm-message"></p><div class="sid-confirm-actions"><button type="button" id="sid-confirm-no">Kembali</button><button type="button" id="sid-confirm-yes">Ya</button></div></dialog>
    `;
    document.body.appendChild(dialog);

    const setupStyle = document.createElement('style');
    setupStyle.textContent = `
        .sid-preview-status[data-tone="setup"] .sid-status-card {
            border-color: #c9ddfa;
        }
        .sid-preview-status[data-tone="setup"] .sid-status-symbol {
            background: #eaf2ff;
            color: #2168d6;
        }
        .sid-preview-status[data-tone="setup"] #sid-status-title {
            color: #2168d6;
        }
        .sid-preview-status[data-tone="setup"] .sid-status-actions {
            flex-direction: column;
            width: 100%;
            align-items: stretch;
        }
        .sid-preview-status[data-tone="setup"] #sid-install-bridge {
            background: #2168d6;
            border: 1px solid #2168d6;
            color: #fff;
            padding: 12px 20px;
            border-radius: 10px;
            font-weight: 700;
            width: 100%;
        }
        .sid-preview-status[data-tone="setup"] #sid-install-bridge:hover {
            background: #1957b8;
        }
        .sid-preview-status[data-tone="setup"] #sid-status-retry {
            background: #ffffff !important;
            color: #2168d6 !important;
            border: 1px solid #c9ddfa !important;
            transition: background .2s, color .2s, border-color .2s;
        }
        .sid-preview-status[data-tone="setup"] #sid-status-retry:hover,
        .sid-preview-status[data-tone="setup"] #sid-status-retry:focus-visible {
            background: #eaf2ff !important;
            color: #1957b8 !important;
            border-color: #2168d6 !important;
        }
        .sid-preview-status[data-tone="setup"] #sid-status-retry svg {
            stroke: currentColor;
        }
        .sid-scan-dialog [hidden] {
            display: none !important;
        }
    `;
    document.head.appendChild(setupStyle);
    const $ = id => dialog.querySelector('#sid-' + id);
    const bridge = 'http://127.0.0.1:17863';
    let selected = -1, busy = false, urls = [], sessionToken = null;
    let verifiedDevice = null, scannerStatus = 'idle', capabilities = null, zoom = 1;
    const pageMeta = new WeakMap();
    let dragFrom = -1;
    const scannerStates = {
        idle: 'Belum diperiksa', bridge: 'Menghubungkan Bridge…',
        listing: 'Mencari perangkat…', checking: 'Memeriksa scanner…',
        ready: 'WIA merespons', offline: 'Scanner tidak merespons',
        unavailable: 'Bridge belum siap', empty: 'Scanner tidak ditemukan',
        scanning: 'Sedang memindai…'
    };
    let statusTimer = null;
    let bridgeRetryTimer = null;
    let bridgeRetryUntil = 0;

    function stopBridgeRetry() {
        clearTimeout(bridgeRetryTimer);
        bridgeRetryTimer = null;
        bridgeRetryUntil = 0;
    }

    function scheduleBridgeRetry() {
        clearTimeout(bridgeRetryTimer);

        if (!dialog.open || Date.now() >= bridgeRetryUntil) {
            stopBridgeRetry();
            return;
        }

        bridgeRetryTimer = setTimeout(async () => {
            if (!dialog.open) {
                stopBridgeRetry();
                return;
            }

            if (busy) {
                scheduleBridgeRetry();
                return;
            }

            if (scannerStatus !== 'unavailable') {
                stopBridgeRetry();
                return;
            }

            await detectDevices();

            if (scannerStatus === 'unavailable') {
                scheduleBridgeRetry();
            } else {
                stopBridgeRetry();
            }
        }, 4000);
    }

    $('install-bridge').addEventListener('click', () => {
        const link = document.createElement('a');
        link.href = '/downloads/SIDOKSPI-Scanner-Setup.exe';
        link.download = 'SIDOKSPI-Scanner-Setup.exe';
        document.body.appendChild(link);
        link.click();
        link.remove();

        bridgeRetryUntil = Date.now() + 300000;

        say(
            'Buka installer yang diunduh. Scanner akan dideteksi secara otomatis setelah instalasi.',
            'setup',
            'Menunggu instalasi Scanner Bridge'
        );

        scheduleBridgeRetry();
    });
    const hideStatus = () => {
        clearTimeout(statusTimer);
        statusTimer = null;
        $('preview-status').hidden = true;
    };
    const statusTitles = {
        progress:'Sedang memproses', success:'Berhasil', error:'Proses gagal',
        warning:'Periksa hasil pemindaian', info:'Informasi'
    };
    const say = (message, tone = 'info', title = '') => {
        clearTimeout(statusTimer);
        statusTimer = null;
        tone = tone === true ? 'error' : tone === false ? 'info' : tone;
        const overlay = $('preview-status');
        overlay.dataset.tone = tone;
        $('message').dataset.tone = tone;
        $('status-title').textContent = title || statusTitles[tone] || statusTitles.info;
        $('message').textContent = message;
        $('status-symbol').innerHTML = tone === 'progress'
            ? '<span class="sid-status-spinner"></span>'
            : icon(tone === 'success' ? 'check' : tone === 'error' ? 'close' : 'alert');
        const persistent = tone === 'error' || tone === 'warning' || tone === 'setup';
        $('status-actions').hidden = !persistent;
        $('install-bridge').hidden = tone !== 'setup';
        $('status-dismiss').hidden = tone === 'setup';
        $('status-retry').hidden = !(tone === 'setup' || ((tone === 'error' || tone === 'warning') && ['offline','empty'].includes(scannerStatus)));
        overlay.hidden = false;
        if (!persistent && tone !== 'progress') statusTimer = setTimeout(hideStatus, 1800);
    };
    $('status-dismiss').addEventListener('click', () => { if (!busy) hideStatus(); });
    $('status-retry').addEventListener('click', () => { if (!busy) detectDevices(); });
    const colorNames = {0:'Hitam putih',2:'Grayscale',3:'Warna'};
    const papers = {
        0:['A4',210,297],1:['Letter',215.9,279.4],3:['Legal',215.9,355.6],
        4:['Ledger',279.4,431.8],5:['Statement',139.7,215.9],6:['Kartu nama',90,55],
        10:['A3',297,420],11:['A5',148,210],12:['A6',105,148],
        21:['B4 (ISO)',250,353],22:['B5 (ISO)',176,250],23:['B6 (ISO)',125,176],
        f4:['F4 / Folio',210,330]
    };
    const paperNames = Object.fromEntries(Object.entries(papers).map(([code,p]) => [code,p[0]]));
    paperNames[100]='Deteksi ukuran otomatis (driver)';
    const paperOrder=['10','0','11','12','21','22','23','f4','1','3','4','5','6'];
    function updatePaperHint() {
        const code=$('paper').value;
        const size=papers[code.replace(/^extent:/,'')];
        $('paper-hint').textContent = size
            ? size[1]+' × '+size[2]+' mm · ukuran scan dan PDF'
            : code==='100'
                ? 'Driver mendeteksi ukuran fisik kertas secara otomatis.'
                : 'Area scan mengikuti pengaturan perangkat. PDF mengikuti ukuran gambar yang diterima.';
    }
    function fillPaper(cap) {
        const el=$('paper');
        el.replaceChildren(new Option('Ikuti scanner (default)',''));
        const native=cap?.paper;
        const nativeValues=new Set(
            native?.kind==='list' && Array.isArray(native.values)
                ? native.values.map(String)
                : native?.kind==='fixed' ? [String(native.current)] : []
        );
        const extentValues=new Set((cap?.extentPapers || []).map(String));
        // True automatic detection is only offered if the scanner reports WIA_PAGE_AUTO.
        if(nativeValues.has('100')) el.add(new Option(paperNames[100],'100'));
        for(const code of paperOrder) {
            if(nativeValues.has(code)) el.add(new Option(paperNames[code],code));
            else if(extentValues.has(code)) el.add(new Option(paperNames[code]+' (area scan)','extent:'+code));
        }
        // Prefer scanner's real automatic mode when supported, otherwise leave its area untouched.
        el.value=nativeValues.has('100')?'100':'';
        updatePaperHint();
    }
    function getPaperMeta(width,height,dpi,choice) {
        const paper=papers[choice.replace(/^extent:/,'')];
        let w=width*72/dpi,h=height*72/dpi;
        const actualW=w*25.4/72,actualH=h*25.4/72;
        let label='Ukuran hasil scan', mismatch=false;
        if(paper) {
            let [,mmW,mmH]=paper;
            if ((width>height)!==(mmW>mmH)) [mmW,mmH]=[mmH,mmW];
            mismatch=Math.abs(actualW-mmW)>Math.max(2,mmW*.015)||Math.abs(actualH-mmH)>Math.max(2,mmH*.015);
            w=mmW*72/25.4; h=mmH*72/25.4; label=paper[0];
        }
        return {w,h,label,mismatch,actualW,actualH,dpi};
    }
    function pageDescription(meta) {
        const mm = pts=>Number((pts*25.4/72).toFixed(1));
        return meta ? meta.label+' · '+mm(meta.w)+' × '+mm(meta.h)+' mm' : '';
    }
    function fillSelect(id, cap, names) {
        const el = $(id); el.replaceChildren(new Option('Default driver',''));
        if (!cap || cap.kind !== 'list' || !Array.isArray(cap.values)) return;
        for (const value of cap.values) {
            if (Object.hasOwn(names,value)) el.add(new Option(names[value],String(value)));
        }
        if (Array.from(el.options).some(o => o.value === String(cap.current))) el.value = String(cap.current);
    }
    function normalizedRange(id,value) {
        const slider=$(id), min=Number(slider.min), max=Number(slider.max), step=Number(slider.step);
        if (value==='' || !Number.isFinite(Number(value)) || !Number.isFinite(step) || step<=0) return Number(slider.value);
        const bounded=Math.min(max,Math.max(min,Number(value)));
        return min+Math.min(Math.floor((max-min)/step),Math.max(0,Math.round((bounded-min)/step)))*step;
    }
    function updateRange(id,value) {
        const slider=$(id),number=$(id+'-value');
        const normalized=normalizedRange(id,value);
        slider.value=String(normalized);
        number.value=slider.value;
    }
    function fillRange(id,cap) {
        const el=$(id),number=$(id+'-value');
        el.dataset.supported = cap?.kind === 'range' && cap.step > 0 && cap.max > cap.min ? 'yes' : 'no';
        if (el.dataset.supported === 'yes') {
            el.min=number.min=cap.min; el.max=number.max=cap.max; el.step=number.step=cap.step;
            updateRange(id,cap.current);
            el.dataset.defaultValue=String(normalizedRange(id,cap.default ?? cap.current));
            number.placeholder='';
        } else {
            el.dataset.defaultValue='';number.value='';number.placeholder='—';
        }
    }
    function resetAdvanced() {
        if(busy||!capabilities)return;
        for(const id of ['brightness','contrast']) {
            if(!$(id).disabled)updateRange(id,$(id).dataset.defaultValue);
        }
        const deskew=$('deskew');
        if(!deskew.disabled) {
            const nominal=capabilities.deskew?.default ?? capabilities.deskew?.current;
            deskew.value=Array.from(deskew.options).some(o=>o.value===String(nominal))?String(nominal):'';
        }
    }
    function applyCapabilities(cap) {
        capabilities = cap;
        $('dpi').replaceChildren();
        for (const value of cap?.dpi || []) $('dpi').add(new Option(value+' DPI',String(value)));
        if (!$('dpi').options.length) $('dpi').add(new Option('Belum tersedia',''));
        else if (cap.dpi.includes(300)) $('dpi').value='300';
        else if (cap.dpi.includes(cap.currentDpi)) $('dpi').value=String(cap.currentDpi);
        fillSelect('color',cap?.color,colorNames);
        fillPaper(cap);
        fillSelect('deskew',cap?.deskew,{0:'Aktif',1:'Nonaktif'});
        fillRange('brightness',cap?.brightness);fillRange('contrast',cap?.contrast);
    }
    function scanSettings() {
        const settings={};
        for(const id of ['brightness','contrast']) if(!$(id).disabled)updateRange(id,$(id+'-value').value);
        for(const id of ['color','deskew','brightness','contrast']) {
            if (!$(id).disabled && $(id).value !== '') settings[id]=Number($(id).value);
        }
        const paper=$('paper').value;
        if (!$('paper').disabled && paper!=='') {
            if(paper.startsWith('extent:')) settings.paperExtent=paper.slice(7);
            else settings.paper=Number(paper);
        }
        return settings;
    }
    function modeHint() {
        const count=scannedPages.length;
        if ($('mode').value==='duplex') {
            $('mode-hint').textContent=count%2 ? 'Balik lembar yang sama, lalu scan sisi belakang.' : 'Scan sisi depan lembar berikutnya, lalu balik secara manual.';
        } else if ($('mode').value==='book') {
            $('mode-hint').textContent='Gunakan scanner flatbed. Scan halaman buku satu per satu; jangan masukkan buku terjilid ke ADF.';
        } else $('mode-hint').textContent='Masukkan satu lembar saja setiap pemindaian.';
    }
    function confirmAction(title, message, label, tone) {
        const popup=$('confirm');
        $('confirm-title').textContent=title;$('confirm-message').textContent=message;
        $('confirm-yes').textContent=label;$('confirm-yes').dataset.tone=tone;
        return new Promise(resolve=>{
            const done=value=>{popup.close();resolve(value);};
            $('confirm-no').onclick=()=>done(false);$('confirm-yes').onclick=()=>done(true);
            popup.oncancel=e=>{e.preventDefault();done(false);};
            popup.showModal();$('confirm-no').focus();
        });
    }
    function setZoom(value) {
        zoom=Math.max(1,Math.min(3,value));
        const meta=selected>=0?pageMeta.get(scannedPages[selected]):null;
        const area=dialog.querySelector('.sid-preview-main');
        if(meta && area.clientWidth>24 && area.clientHeight>24) {
            const fit=Math.min((area.clientWidth-24)/meta.w,(area.clientHeight-24)/meta.h);
            $('image').style.width=(meta.w*fit*zoom)+'px';
            $('image').style.height=(meta.h*fit*zoom)+'px';
        }
        $('image').style.setProperty('--sid-zoom',zoom);
        $('zoom-out').disabled=selected<0||zoom<=1;
        $('zoom-in').disabled=selected<0||zoom>=3;
    }
    function setFullscreen(active) {
        dialog.classList.toggle('sid-is-fullscreen',active);
        $('fullscreen').innerHTML=icon(active?'shrink':'expand');
        $('fullscreen').title=active?'Keluar layar penuh':'Layar penuh preview';
        $('fullscreen').setAttribute('aria-label',$('fullscreen').title);
        $('fullscreen').setAttribute('aria-pressed',String(active));
        setZoom(1);
        requestAnimationFrame(()=>setZoom(1));
    }
    $('fullscreen').onclick=()=>setFullscreen(!dialog.classList.contains('sid-is-fullscreen'));
    $('zoom-in').onclick=()=>setZoom(zoom+0.25);
    $('zoom-out').onclick=()=>setZoom(zoom-0.25);
    $('mode').addEventListener('change',controls);
    $('paper').addEventListener('change',updatePaperHint);
    if(typeof ResizeObserver!=='undefined') new ResizeObserver(()=>setZoom(zoom)).observe(dialog.querySelector('.sid-preview-main'));
    for(const id of ['brightness','contrast']) {
        const slider=$(id),number=$(id+'-value');
        slider.addEventListener('input',()=>{number.value=slider.value;});
        number.addEventListener('input',()=>{
            if(number.value!=='' && number.validity.valid)slider.value=number.value;
        });
        number.addEventListener('change',()=>updateRange(id,number.value));
        number.addEventListener('blur',()=>{if(!number.disabled)updateRange(id,number.value);});
        number.addEventListener('keydown',e=>{
            if(e.key==='Enter'){e.preventDefault();updateRange(id,number.value);number.blur();}
        });
    }
    $('reset-advanced').addEventListener('click',resetAdvanced);
    function revoke() { urls.forEach(URL.revokeObjectURL); urls = []; }
    function controls() {
        $('connect').disabled = busy;
        const allow = !busy && !!verifiedDevice && !!capabilities;
        $('dpi').disabled = !allow;
        $('mode').disabled = busy;
        for(const id of ['color','paper','deskew']) $(id).disabled=!allow||$(id).options.length<=1;
        for(const id of ['brightness','contrast']) $(id+'-value').disabled=$(id).disabled=!allow||$(id).dataset.supported!=='yes';
        $('reset-advanced').disabled=!allow||['brightness','contrast','deskew'].every(id=>$(id).disabled);
        $('device').disabled = busy || !$('device').value;
        $('scan').disabled = !allow || verifiedDevice !== $('device').value || !$('dpi').value;
                $('scan-label').textContent = $('mode').value==='duplex' ? (scannedPages.length%2?'Scan sisi belakang':'Scan sisi depan') : (scannedPages.length?'Scan halaman berikutnya':'Scan halaman pertama');
        $('page-label').textContent = selected < 0 ? '' : 'Halaman '+(selected+1)+' dari '+scannedPages.length+' · '+pageDescription(pageMeta.get(scannedPages[selected]));
        modeHint(); setZoom(zoom);
        $('cancel').disabled = busy;
        $('finish').disabled = busy || !scannedPages.length;
        $('pages').querySelectorAll('.sid-page').forEach(el=>{el.draggable=!busy && scannedPages.length>1;el.disabled=busy;});
        $('order-hint').hidden=scannedPages.length<2;
        $('rotate').disabled = busy || selected < 0;
        $('remove').disabled = busy || selected < 0;
        $('count').textContent = scannedPages.length + ' halaman';
        $('connection').textContent = scannerStates[scannerStatus];
        $('connection').classList.toggle('is-connected', scannerStatus === 'ready');
        $('connection').classList.toggle('is-progress', ['bridge','listing','checking','scanning'].includes(scannerStatus));
        $('connection').classList.toggle('is-offline', ['offline','unavailable','empty'].includes(scannerStatus));
        $('pages').hidden = scannedPages.length === 0;
        dialog.querySelector('.sid-tools').hidden = scannedPages.length === 0;
    }
    function clearDrag() {
        dragFrom=-1;
        $('pages').querySelectorAll('.sid-page').forEach(button=>button.classList.remove('sid-dragging','sid-drop-before','sid-drop-after'));
    }
    function movePage(from, target, placeAfter=false, focus=false) {
        if(busy || from<0 || target<0 || from>=scannedPages.length || target>=scannedPages.length || from===target) return;
        const selectedBlob=scannedPages[selected];
        const [page]=scannedPages.splice(from,1);
        const dest=target+(placeAfter?1:0)-(from<target?1:0);
        scannedPages.splice(dest,0,page);
        selected=scannedPages.indexOf(selectedBlob);
        clearDrag(); render();
        say('Urutan PDF diperbarui: halaman '+(from+1)+' dipindahkan ke posisi '+(dest+1)+'.','success');
        if(focus) $('pages').children[dest]?.focus();
    }
    function render() {
        const scroll=$('pages').scrollTop;
        revoke();
        $('pages').replaceChildren();
        scannedPages.forEach((blob, index) => {
            const url = URL.createObjectURL(blob); urls.push(url);
            const button = document.createElement('button');
            button.type = 'button'; button.className = index === selected ? 'sid-page selected' : 'sid-page';
            button.setAttribute('aria-pressed', String(index === selected));
            button.setAttribute('aria-label','Halaman '+(index+1)+' · '+pageDescription(pageMeta.get(blob)));
            button.title='Seret untuk mengatur urutan (Alt + ↑/↓)';
            const meta=pageMeta.get(blob);
            const image = new Image(); image.src = url; image.alt = ''; image.draggable=false;
            if(meta) image.style.aspectRatio=meta.w+' / '+meta.h;
            const label = document.createElement('span'); label.className='sid-thumb-label'; label.innerHTML=icon('grip');
            const number=document.createElement('span'); number.textContent='Hal. '+(index+1); label.append(number);
            button.append(image, label); button.onclick = () => { if(busy || dragFrom>=0) return; selected = index; setZoom(1); render(); };
            button.addEventListener('dragstart',e=>{
                if(busy || scannedPages.length<2){e.preventDefault();return;}
                dragFrom=index;e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain','sid-page:'+index);
                button.classList.add('sid-dragging');
            });
            button.addEventListener('dragover',e=>{
                if(dragFrom<0||busy||dragFrom===index)return;
                e.preventDefault();e.dataTransfer.dropEffect='move';
                const after=e.clientY>button.getBoundingClientRect().top+button.clientHeight/2;
                $('pages').querySelectorAll('.sid-page').forEach(b=>b.classList.remove('sid-drop-before','sid-drop-after'));
                button.classList.add(after?'sid-drop-after':'sid-drop-before');
            });
            button.addEventListener('dragleave',e=>{if(!button.contains(e.relatedTarget))button.classList.remove('sid-drop-before','sid-drop-after');});
            button.addEventListener('drop',e=>{
                if(dragFrom<0||busy)return;
                e.preventDefault();e.stopPropagation();
                const after=e.clientY>button.getBoundingClientRect().top+button.clientHeight/2,from=dragFrom;
                clearDrag();movePage(from,index,after,true);
            });
            button.addEventListener('dragend',clearDrag);
            button.addEventListener('keydown',e=>{
                if(!e.altKey||busy)return;
                const delta=e.key==='ArrowUp'?-1:e.key==='ArrowDown'?1:0;
                if(delta){e.preventDefault();movePage(index,index+delta,delta>0,true);}
            });
            $('pages').append(button);
        });
        $('pages').scrollTop=scroll;
        $('image').hidden = selected < 0;
        $('empty').hidden = selected >= 0;
        if (selected >= 0) $('image').src = urls[selected]; else $('image').removeAttribute('src');
        controls();
    }
    function setBusy(value) { busy = value; controls(); }
    async function api(path, body = {}) {
        if (path !== '/session' && !sessionToken) throw new Error('Hubungkan ulang scanner terlebih dahulu.');
        const headers = {'Content-Type':'application/json','X-SIDOKSPI-Client':'scanner-v3'};
        if (sessionToken) headers['X-SIDOKSPI-Token'] = sessionToken;
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), path === '/scan' ? 100000 : path === '/session' ? 5000 : 22000);
        try {
            const response = await fetch(bridge + path, {
                method: 'POST', headers,
                body: JSON.stringify(body), mode:'cors', credentials:'omit',
                cache:'no-store', signal:controller.signal
            });
            if (!response.ok) {
                const message = await response.json().catch(() => ({}));
                throw new Error(message.error || 'Scanner Bridge: HTTP ' + response.status);
            }
            return path === '/scan' ? await response.blob() : await response.json();
        } catch (error) {
            if (error.name === 'AbortError') throw new Error('Scanner belum merespons. Periksa perangkat sebelum mencoba lagi.');
            if (error instanceof TypeError) throw new Error('Scanner Bridge belum terhubung. Jalankan instalasi Scanner Bridge di komputer ini, izinkan akses jaringan lokal jika diminta, lalu klik Deteksi ulang perangkat.');
            throw error;
        } finally { clearTimeout(timeout); }
    }
    function close() {
        stopBridgeRetry();
        hideStatus(); revoke(); scannedPages = []; selected = -1; verifiedDevice = null; scannerStatus = 'idle';
        $('device').replaceChildren(new Option('Belum terhubung',''));
        sessionToken = null; applyCapabilities(null); setFullscreen(false); dialog.close(); render(); openScannerButton.focus();
    }
    openScannerButton.addEventListener('click', () => {
        say('Menghubungkan ke Scanner Bridge di komputer ini…','progress','Menghubungkan scanner');
        dialog.showModal(); render(); detectDevices();
    });
    // Native dialog is modal: Escape and outside click never dismiss a scan.
    dialog.addEventListener('cancel', e => e.preventDefault());
    window.addEventListener('beforeunload', e => {
        if (dialog.open && (busy || scannedPages.length)) { e.preventDefault(); e.returnValue = ''; }
    });
    async function probeSelectedDevice() {
        verifiedDevice = null; applyCapabilities(null);
        const deviceId = $('device').value;
        if (!deviceId) {
            scannerStatus = 'empty';
            say('Scanner Bridge sudah terhubung. Nyalakan scanner dan periksa kabel, Wi-Fi, atau driver.', 'warning','Scanner tidak terdeteksi');
            controls(); return;
        }
        scannerStatus = 'checking'; controls();
        say('Memeriksa koneksi dan kemampuan scanner…','progress','Memeriksa scanner');
        try {
            const result = await api('/probe', {deviceId});
            if (result.ready !== true || !result.capabilities || !Array.isArray(result.capabilities.dpi) || !result.capabilities.dpi.length) throw new Error('Kemampuan scanner belum tersedia. Pastikan Bridge terbaru berjalan.');
            applyCapabilities(result.capabilities);
            verifiedDevice = deviceId;
            scannerStatus = 'ready';
            say('Pemeriksaan WIA berhasil. Klik Scan untuk mulai memindai.','success','Scanner siap');
        } catch (e) {
            scannerStatus = 'offline';
            say('Periksa daya, USB, Wi-Fi, atau driver, lalu deteksi ulang. ' + e.message, true,'Scanner tidak merespons');
        }
        controls();
    }
    $('device').addEventListener('change', async () => {
        if (busy) return;
        setBusy(true);
        try { await probeSelectedDevice(); } finally { setBusy(false); }
    });
    async function detectDevices() {
        if (busy) return;
        verifiedDevice = null; sessionToken = null; scannerStatus = 'bridge';
        $('device').replaceChildren(new Option('Mendeteksi perangkat…',''));
        setBusy(true); say('Menyiapkan koneksi ke perangkat di komputer ini.','progress','Menghubungkan Scanner Bridge');
        try {
            const session = await api('/session');
            if (typeof session.token !== 'string' || !session.token || session.probeSupported !== true || session.capabilityVersion !== 2) {
                throw new Error('Scanner Bridge lama masih berjalan. Hentikan dan jalankan ulang Bridge terbaru.');
            }
            sessionToken = session.token;
            scannerStatus = 'listing'; controls();
            say('Mencari scanner yang terdaftar di Windows.','progress','Mendeteksi perangkat');
            const result = await api('/devices');
            $('device').replaceChildren();
            for (const device of result.devices || []) $('device').add(new Option(device.name, device.id));
            if (!$('device').options.length) $('device').add(new Option('Tidak ada perangkat WIA',''));
            await probeSelectedDevice();
        } catch (e) {
            sessionToken = null; verifiedDevice = null; scannerStatus = 'unavailable';
            $('device').replaceChildren(new Option('Belum terhubung',''));
            say(
                'Instal Scanner Bridge untuk menghubungkan scanner dengan SIDOKSPI. Jika sudah terpasang, pastikan bridge aktif dan izin jaringan lokal diberikan.',
                'setup',
                'Siapkan Scanner Bridge'
            );
        } finally { setBusy(false); }
    }
    $('connect').addEventListener('click', detectDevices);
    $('scan').addEventListener('click', async () => {
        if (busy || !verifiedDevice || verifiedDevice !== $('device').value) return;
        if (scannedPages.length >= 100) { say('Maksimal 100 halaman dalam satu sesi.',true); return; }
        const dpi=Number($('dpi').value), settings=scanSettings(), paperChoice=$('paper').value;
        scannerStatus = 'scanning'; setBusy(true); say('Tunggu sampai pemindaian selesai. Batas waktu 90 detik.','progress','Memindai halaman '+(scannedPages.length+1));
        try {
            const blob = await api('/scan', {deviceId:$('device').value,dpi,settings});
            if (!blob.size || blob.type !== 'image/jpeg') throw new Error('Scanner tidak mengembalikan gambar JPEG yang valid.');
            if (blob.size > maxSizeBytes) throw new Error('Hasil scan terlalu besar. Gunakan 150 DPI.');
            // Confirm decodability before accepting the scan.
            const bitmap = await createImageBitmap(blob);
            const meta=getPaperMeta(bitmap.width,bitmap.height,dpi,paperChoice);bitmap.close();
            scannerStatus = 'ready'; pageMeta.set(blob,meta); setZoom(1); scannedPages.push(blob); selected = scannedPages.length - 1; render();
            if(meta.mismatch) say('Halaman '+(selected+1)+' diterima, tetapi area driver berbeda ('+meta.actualW.toFixed(1)+' × '+meta.actualH.toFixed(1)+' mm). PDF memakai '+pageDescription(meta)+' tanpa memotong isi. Periksa preview.','warning');
            else say(pageDescription(meta),'success','Halaman '+(selected+1)+' berhasil dipindai');
        } catch (e) {
            verifiedDevice = null; scannerStatus = 'offline';
            say('Halaman sebelumnya tetap tersimpan dalam sesi ini. Deteksi ulang perangkat sebelum mencoba lagi. ' + e.message, true,'Pemindaian gagal');
        } finally { setBusy(false); }
    });
    $('remove').onclick = async () => { if (busy || selected < 0 || !await confirmAction('Hapus halaman?','Halaman terpilih akan dihapus dari sesi scan.','Hapus','error')) return; scannedPages.splice(selected,1); selected = Math.min(selected,scannedPages.length-1); render(); };
    $('rotate').onclick = async () => {
        if (busy || selected < 0) return;
        const index = selected;
        setBusy(true);
        try {
            const bitmap = await createImageBitmap(scannedPages[index]);
            const canvas = document.createElement('canvas');
            canvas.width = bitmap.height; canvas.height = bitmap.width;
            const ctx = canvas.getContext('2d'); ctx.translate(canvas.width,0); ctx.rotate(Math.PI/2); ctx.drawImage(bitmap,0,0); bitmap.close();
            const blob = await new Promise(resolve => canvas.toBlob(resolve,'image/jpeg',0.90));
            if (!blob) throw new Error('Gagal memutar halaman.');
            const meta=pageMeta.get(scannedPages[index]);
            if(meta) pageMeta.set(blob,{...meta,w:meta.h,h:meta.w,actualW:meta.actualH,actualH:meta.actualW}); scannedPages[index] = blob; render();
        } catch (e) { say(e.message,true); } finally { setBusy(false); }
    };
    $('cancel').onclick = async () => { if (!busy && await confirmAction('Batalkan pemindaian?', 'Semua halaman dalam sesi ini akan dibuang.','Ya, batalkan','error')) close(); };
    $('finish').onclick = async () => {
        const oddDuplex = $('mode').value==='duplex' && scannedPages.length%2;
        const mismatched=scannedPages.filter(blob=>pageMeta.get(blob)?.mismatch).length;
        const note=(oddDuplex ? ' Jumlah halaman ganjil; pastikan tidak ada sisi belakang yang tertinggal.' : '')+(mismatched ? ' '+mismatched+' halaman memiliki area scan berbeda dari ukuran pilihan. Isi dipertahankan tanpa crop; pastikan preview sudah benar.' : '');
        if (busy || !scannedPages.length || !await confirmAction('Selesaikan pemindaian?', 'Gabungkan '+scannedPages.length+' halaman menjadi satu PDF.'+note,'Ya, selesai','success')) return;
        setBusy(true); say('Menggabungkan '+scannedPages.length+' halaman.','progress','Menyusun PDF');
        try {
            const pdfBlob = await createPdf();
            if (pdfBlob.size > maxSizeBytes) throw new Error('PDF melebihi ' + maxSizeMB + ' MB. Hapus halaman atau scan ulang dengan resolusi lebih rendah.');
            const pdfFile = new File([pdfBlob],pdfFilename(titleInput?.value),{type:'application/pdf'});
            const transfer = new DataTransfer(); transfer.items.add(pdfFile); fileInput.files = transfer.files;
            clearGeneratedScan();
            generatedScan = fileInput.files[0];
            fileInput.dispatchEvent(new Event('change',{bubbles:true})); showSelectedFile(generatedScan);
            say('Berkas siap dilampirkan.','success','PDF berhasil dibuat');
            await new Promise(resolve=>setTimeout(resolve,1000));
            close(); showMessage('PDF hasil scan siap. Lengkapi metadata lalu simpan.', 'success');
        } catch (e) { say(e.message,true); } finally { setBusy(false); }
    };
    window.addEventListener('pagehide', revoke);

    async function createPdf() {
        const encoder = new TextEncoder();

        const chunks = [];
        const offsets = [];

        let currentLength = 0;

        function addBytes(bytes) {
            chunks.push(bytes);
            currentLength += bytes.length;
        }

        function addText(text) {
            addBytes(encoder.encode(text));
        }

        const objects = [];

        function setObject(number, content) {
            objects[number] = content;
        }

        function setBinaryObject(number, header, binary) {
            objects[number] = {
                header: header,
                binary: binary
            };
        }

        addText('%PDF-1.4\n');

        setObject(1, '<< /Type /Catalog /Pages 2 0 R >>');

        const pageReferences = [];
        let nextObject = 3;


        for (let i = 0; i < scannedPages.length; i++) {
            const blob = scannedPages[i];

            const imageBytes = new Uint8Array(
                await blob.arrayBuffer()
            );

            const image = new Image();
            const imageUrl = URL.createObjectURL(blob);

            try {
                await new Promise(function (resolve, reject) {
                    image.onload = resolve;
                    image.onerror = reject;
                    image.src = imageUrl;
                });

                const imageWidth = image.naturalWidth;
                const imageHeight = image.naturalHeight;
                const meta = pageMeta.get(blob);
                if(!meta) throw new Error('Ukuran halaman belum tersedia. Scan ulang halaman '+(i+1)+'.');
                const pageWidth = meta.w;
                const pageHeight = meta.h;

                const scale = Math.min(
                    pageWidth / imageWidth,
                    pageHeight / imageHeight
                );

                const drawWidth = imageWidth * scale;
                const drawHeight = imageHeight * scale;

                const x = (pageWidth - drawWidth) / 2;
                const y = (pageHeight - drawHeight) / 2;

                const imageObject = nextObject++;
                const contentObject = nextObject++;
                const pageObject = nextObject++;

                pageReferences.push(pageObject + ' 0 R');

                const imageHeader =
                    '<< /Type /XObject /Subtype /Image' +
                    ' /Width ' + imageWidth +
                    ' /Height ' + imageHeight +
                    ' /ColorSpace /DeviceRGB' +
                    ' /BitsPerComponent 8' +
                    ' /Filter /DCTDecode' +
                    ' /Length ' + imageBytes.length +
                    ' >>\nstream\n';

                setBinaryObject(
                    imageObject,
                    imageHeader,
                    imageBytes
                );

                const content =
                    'q\n' +
                    drawWidth.toFixed(2) + ' 0 0 ' +
                    drawHeight.toFixed(2) + ' ' +
                    x.toFixed(2) + ' ' +
                    y.toFixed(2) + ' cm\n' +
                    '/Im0 Do\n' +
                    'Q\n';

                const contentBytes = encoder.encode(content);

                setObject(
                    contentObject,
                    '<< /Length ' + contentBytes.length +
                    ' >>\nstream\n' +
                    content +
                    'endstream'
                );

                setObject(
                    pageObject,
                    '<< /Type /Page' +
                    ' /Parent 2 0 R' +
                    ' /MediaBox [0 0 ' +
                    pageWidth.toFixed(3) + ' ' + pageHeight.toFixed(3) + ']' +
                    ' /Resources << /XObject << /Im0 ' +
                    imageObject + ' 0 R >> >>' +
                    ' /Contents ' + contentObject + ' 0 R' +
                    ' >>'
                );

            } finally {
                URL.revokeObjectURL(imageUrl);
            }
        }

        setObject(
            2,
            '<< /Type /Pages' +
            ' /Kids [' + pageReferences.join(' ') + ']' +
            ' /Count ' + scannedPages.length +
            ' >>'
        );

        const totalObjects = objects.length;

        for (let i = 1; i < totalObjects; i++) {
            offsets[i] = currentLength;

            addText(i + ' 0 obj\n');

            const object = objects[i];

            if (typeof object === 'string') {
                addText(object);
            } else {
                addText(object.header);
                addBytes(object.binary);
                addText('\nendstream');
            }

            addText('\nendobj\n');
        }

        const xrefOffset = currentLength;

        addText('xref\n');
        addText('0 ' + totalObjects + '\n');
        addText('0000000000 65535 f \n');

        for (let i = 1; i < totalObjects; i++) {
            addText(
                String(offsets[i]).padStart(10, '0') +
                ' 00000 n \n'
            );
        }

        addText(
            'trailer\n' +
            '<< /Size ' + totalObjects +
            ' /Root 1 0 R >>\n' +
            'startxref\n' +
            xrefOffset + '\n' +
            '%%EOF'
        );

        return new Blob(chunks, {
            type: 'application/pdf'
        });
    }

});
