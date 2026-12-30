(() => {
    'use strict';
    const ready = fn => document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', fn, {once:true}) : fn();
    const svg = (path) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + path + '</svg>';
    const icons = {
        success: svg('<path d="m5 12 4 4 10-10"/>'),
        error: svg('<path d="m6 6 12 12M18 6 6 18"/>'),
        warning: svg('<path d="M12 7v6M12 17h.01"/><circle cx="12" cy="12" r="9"/>'),
        info: svg('<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/>'),
        archive: svg('<rect x="3" y="3" width="18" height="5" rx="1"/><path d="M5 8v13h14V8M9 12h6"/>'),
        delete: svg('<path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7m4-7v7"/>'),
    };
    const titles = {success:'Berhasil', error:'Gagal', warning:'Perhatian', info:'Informasi'};
    let feedbackDialog, confirmDialog, pendingForm = null, pendingFocus = null;
    const queue = [];
    function modalSupported() {
        return typeof HTMLDialogElement !== 'undefined' && typeof HTMLDialogElement.prototype.showModal === 'function';
    }
    function makeDialog(className, markup) {
        const el = document.createElement('dialog');
        el.className = className;
        el.innerHTML = markup;
        document.body.append(el);
        return el;
    }
    function nextFeedback() {
        if (!queue.length || feedbackDialog?.open) return;
        const item = queue.shift();
        if (!modalSupported()) { window.alert(item.title + '\n' + item.message); item.resolve({isConfirmed:true}); nextFeedback(); return; }
        if (!feedbackDialog) {
            feedbackDialog = makeDialog('sid-action-dialog sid-feedback-dialog',
                '<span class="sid-dialog-icon" aria-hidden="true"></span><h2 id="sid-feedback-title"></h2><p class="sid-dialog-message"></p><div class="sid-dialog-buttons"><button type="button" class="sid-dialog-primary">OK</button></div>');
            feedbackDialog.setAttribute('aria-labelledby','sid-feedback-title');
            feedbackDialog.querySelector('button').addEventListener('click',()=>feedbackDialog.close());
        }
        feedbackDialog.dataset.tone = item.tone;
        feedbackDialog.querySelector('.sid-dialog-icon').innerHTML = icons[item.tone];
        feedbackDialog.querySelector('h2').textContent = item.title;
        feedbackDialog.querySelector('p').textContent = item.message;
        feedbackDialog.addEventListener('close',()=>{item.resolve({isConfirmed:true});nextFeedback();},{once:true});
        feedbackDialog.showModal();
        feedbackDialog.querySelector('button').focus();
    }
    function showFeedback(tone, message, title) {
        if (!Object.hasOwn(titles,tone)) tone='info';
        const text = String(message ?? '').trim();
        if (!text) return Promise.resolve({isConfirmed:false});
        return new Promise(resolve=>{
            queue.push({tone,message:text,title:title || titles[tone],resolve});
            nextFeedback();
        });
    }
    function openConfirm(form, trigger) {
        if (!confirmDialog) {
            confirmDialog = makeDialog('sid-action-dialog sid-confirm-dialog',
                '<span class="sid-dialog-icon" aria-hidden="true"></span><h2 id="sid-confirm-title"></h2><p class="sid-dialog-file" hidden></p><p class="sid-dialog-message"></p><div class="sid-dialog-buttons"><button type="button" class="sid-dialog-cancel">Batal</button><button type="button" class="sid-dialog-primary"></button></div>');
            confirmDialog.setAttribute('aria-labelledby','sid-confirm-title');
            confirmDialog.querySelector('.sid-dialog-cancel').addEventListener('click',()=>confirmDialog.close());
            confirmDialog.addEventListener('close',()=>{
                pendingForm=null;
                if(pendingFocus?.isConnected)pendingFocus.focus();
                pendingFocus=null;
            });
            confirmDialog.querySelector('.sid-dialog-primary').addEventListener('click',()=>{
                const action = pendingForm;
                if (!action?.isConnected) { confirmDialog.close(); return; }
                const button = confirmDialog.querySelector('.sid-dialog-primary');
                if(button.disabled)return;
                button.disabled=true;
                // Native submission only after explicit confirmation; no recursion through the handler.
                HTMLFormElement.prototype.submit.call(action);
                confirmDialog.close();
            });
        }
        if (confirmDialog.open) return;
        pendingForm=form; pendingFocus=trigger;
        const isArchive=form.dataset.confirmKind==='archive';
        confirmDialog.dataset.tone=isArchive?'warning':'error';
        confirmDialog.querySelector('.sid-dialog-icon').innerHTML=icons[isArchive?'archive':'delete'];
        confirmDialog.querySelector('h2').textContent=isArchive?'Arsipkan berkas?':'Hapus berkas?';
        const name=confirmDialog.querySelector('.sid-dialog-file');
        name.textContent=form.dataset.fileLabel || '';
        name.hidden=!name.textContent;
        confirmDialog.querySelector('.sid-dialog-message').textContent=isArchive
            ? 'Berkas akan dipindahkan ke arsip. Setelah diarsipkan, berkas tidak dapat diedit, dihapus, atau diaktifkan kembali.'
            : 'Metadata berkas akan dihapus. File Google Drive dipindahkan ke Sampah; file lokal dihapus. Tindakan ini tidak dapat dibatalkan dari SIDOKSPI.';
        const button=confirmDialog.querySelector('.sid-dialog-primary');
        button.disabled=false; button.textContent=isArchive?'Ya, arsipkan':'Ya, hapus';
        confirmDialog.showModal(); confirmDialog.querySelector('.sid-dialog-cancel').focus();
    }
    function bindFullscreen() {
        const panel=document.getElementById('sid-detail-preview');
        const button=document.getElementById('sid-detail-fullscreen');
        const label=document.getElementById('sid-detail-fullscreen-label');
        if(!panel||!button||!label)return;
        const expanded=()=>document.fullscreenElement===panel || panel.classList.contains('sid-detail-expanded');
        const update=()=>{
            const active=expanded();
            button.setAttribute('aria-pressed',String(active));
            label.textContent=active?'Keluar Layar Penuh':'Layar Penuh';
            button.querySelector('path').setAttribute('d',active?'M3 8h5V3M21 8h-5V3M8 21v-5H3M16 21v-5h5':'M8 3H3v5M16 3h5v5M3 16v5h5M21 16v5h-5');
        };
        const fallback=active=>{
            panel.classList.toggle('sid-detail-expanded',active);
            document.documentElement.classList.toggle('sid-detail-fullscreen-active',active);
            update();
        };
        button.addEventListener('click',async()=>{
            if(expanded()){
                if(document.fullscreenElement===panel){try{await document.exitFullscreen();}catch{/* Escape remains available. */}}
                else fallback(false);
                return;
            }
            try {
                if(typeof panel.requestFullscreen!=='function')throw new Error('unavailable');
                await panel.requestFullscreen();
            } catch {fallback(true);}
            update();
        });
        document.addEventListener('fullscreenchange',update);
        document.addEventListener('keydown',e=>{
            if(e.key==='Escape'&&panel.classList.contains('sid-detail-expanded')){fallback(false);button.focus();}
        });
    }
    function attachmentName(header, fallback) {
        const encoded=header.match(/filename\*\s*=\s*UTF-8''([^;]+)/i);
        const plain=header.match(/filename\s*=\s*(?:"([^"]+)"|([^;]+))/i);
        let name=plain?.[1]||plain?.[2]||fallback||'berkas';
        if(encoded){try{name=decodeURIComponent(encoded[1].trim());}catch{/* use plain fallback */}}
        return name.trim().replace(/[\\/\u0000-\u001f\u007f]/g,'-')||'berkas';
    }
    async function download(link,url) {
        if(link.dataset.sidDownloading==='true')return;
        link.dataset.sidDownloading='true';link.setAttribute('aria-busy','true');
        try {
            const response=await fetch(url,{credentials:'same-origin',redirect:'error'});
            const disposition=response.headers.get('Content-Disposition')||'';
            if(!response.ok||!/^attachment\b/i.test(disposition))throw new Error('download failed');
            const file=await response.blob();
            const objectUrl=URL.createObjectURL(file);
            const a=document.createElement('a');
            a.href=objectUrl;a.download=attachmentName(disposition,'berkas');
            document.body.append(a);a.click();a.remove();
            setTimeout(()=>URL.revokeObjectURL(objectUrl),60000);
            showFeedback('success',a.download,'Unduhan dimulai');
        } catch {
            showFeedback('error','Berkas tidak dapat diunduh. Periksa ketersediaan file atau koneksi Google Drive, lalu coba kembali.','Unduhan gagal');
        } finally {
            delete link.dataset.sidDownloading;link.removeAttribute('aria-busy');
        }
    }
    ready(()=>{
        bindFullscreen();
        // Delegation works even when File Explorer replaces results through AJAX.
        document.addEventListener('submit',e=>{
            const form=e.target;
            if(!(form instanceof HTMLFormElement)||!form.matches('.sid-file-action-form[data-confirm-kind]')||!modalSupported())return;
            e.preventDefault();e.stopImmediatePropagation();
            openConfirm(form,e.submitter||document.activeElement);
        },true);
        document.addEventListener('click',e=>{
            if(e.defaultPrevented||e.button!==0||e.altKey||e.ctrlKey||e.metaKey||e.shiftKey)return;
            const link=e.target.closest?.('a[href]');
            if(!link||link.hasAttribute('download')||link.target==='_blank')return;
            const url=new URL(link.href,location.href);
            if(url.origin!==location.origin||!(/\/(?:dokumen|sk)\/[^/]+\/download\/?$/.test(url.pathname)))return;
            e.preventDefault();e.stopImmediatePropagation();download(link,url.href);
        },true);
        // Redirect flash messages are rendered by the server; no simulated success.
        document.querySelectorAll('[data-sid-flash]').forEach(el=>{
            const message=el.textContent.trim();
            if(message){el.hidden=true;showFeedback(el.dataset.sidFlash,message);}
        });
        // The existing category AJAX code may use SIDFeedback.show; keep its API
        // and replace only the status popup on category pages, not confirmations.
        if(document.querySelector('.kategori-page') && window.SIDFeedback && typeof window.SIDFeedback.show==='function'){
            try { window.SIDFeedback.show=(tone,message)=>showFeedback(tone,message); } catch { /* keep the existing popup API if immutable */ }
        }
        // Some category inline edits only update the existing status region.
        const status=document.getElementById('kategoriSaveStatus');
        if(status && typeof MutationObserver!=='undefined'){
            let previous='';
            new MutationObserver(()=>{
                const message=status.textContent.trim();
                if(!message){previous='';return;}
                if(message===previous)return;
                previous=message;
                const failed=/gagal|tidak berhasil|belum tersimpan/i.test(message);
                if(!failed&&!/berhasil|tersimpan|diperbarui|dihapus/i.test(message))return;
                // Do not duplicate an already visible/queued notification.
                if(feedbackDialog?.open||queue.length||window.Swal?.isVisible?.())return;
                showFeedback(failed?'error':'success',message);
            }).observe(status,{childList:true,subtree:true,characterData:true});
        }
    });
})();
