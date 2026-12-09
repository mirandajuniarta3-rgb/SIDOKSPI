document.addEventListener('DOMContentLoaded', function () {
    const fileInput = document.getElementById('document-file');
    const dropzone = document.getElementById('file-dropzone');
    const selectedFile = document.getElementById('selected-file');
    const selectedFileName = document.getElementById('selected-file-name');
    const selectedFileSize = document.getElementById('selected-file-size');
    const removeFileButton = document.getElementById('remove-selected-file');
    const openScannerButton = document.getElementById('open-scanner');

    if (!fileInput) return;

    const maxSizeMB = Number(fileInput.dataset.maxSize || 20);
    const maxSizeBytes = maxSizeMB * 1024 * 1024;

    let cameraStream = null;
    let scannedPages = [];
    let isCapturing = false;
    let isCreatingPdf = false;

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
        if (!file) {
            if (selectedFile) selectedFile.hidden = true;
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
        }
    }

    function validateFile(file) {
        if (!file) return false;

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

        if (!file) return;

        if (!validateFile(file)) {
            this.value = '';

            if (selectedFile) selectedFile.hidden = true;

            return;
        }

        showSelectedFile(file);
    });

    if (removeFileButton) {
        removeFileButton.addEventListener('click', function (event) {
            event.preventDefault();

            fileInput.value = '';

            if (selectedFile) {
                selectedFile.hidden = true;
            }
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

                dropzone.classList.add('drag-over');
            });
        });

        ['dragleave', 'drop'].forEach(function (eventName) {
            dropzone.addEventListener(eventName, function (event) {
                event.preventDefault();
                event.stopPropagation();

                dropzone.classList.remove('drag-over');
            });
        });

        dropzone.addEventListener('drop', function (event) {
            const file = event.dataTransfer?.files?.[0];

            if (!file || !validateFile(file)) return;

            const transfer = new DataTransfer();
            transfer.items.add(file);

            fileInput.files = transfer.files;

            fileInput.dispatchEvent(
                new Event('change', { bubbles: true })
            );
        });
    }

    // ==========================================
    // PEMINDAI DOKUMEN
    // ==========================================

    if (!openScannerButton) return;

    // Mencegah modal dibuat dua kali.
    const oldModal = document.getElementById('scanner-modal');

    if (oldModal) oldModal.remove();

    const modal = document.createElement('div');

    modal.id = 'scanner-modal';
    modal.className = 'uf-scanner-modal';
    modal.hidden = true;

    modal.innerHTML = `
        <div class="uf-scanner-box">

            <div class="uf-scanner-header">
                <div>
                    <h3>Scan Berkas</h3>
                    <p>Pindai halaman dokumen menggunakan kamera.</p>
                </div>

                <button
                    type="button"
                    id="close-scanner"
                    aria-label="Tutup pemindai"
                >
                    &times;
                </button>
            </div>

            <div class="uf-scanner-body">

                <div class="uf-camera-container">

                    <video
                        id="scanner-video"
                        autoplay
                        playsinline
                        muted
                        hidden
                    ></video>

                    <div
                        id="scanner-placeholder"
                        class="uf-scanner-placeholder"
                    >
                        <div>📷</div>
                        <strong>Kamera belum diaktifkan</strong>
                        <p>Tekan tombol Aktifkan Kamera untuk memulai.</p>
                    </div>

                </div>

                <div
                    id="scanner-message"
                    class="uf-scanner-message"
                    aria-live="polite"
                >
                    Aktifkan kamera untuk mulai memindai.
                </div>

                <div class="uf-scanner-actions">

                    <button
                        type="button"
                        id="start-camera"
                    >
                        Aktifkan Kamera
                    </button>

                    <button
                        type="button"
                        id="capture-page"
                        disabled
                    >
                        Ambil Halaman
                    </button>

                    <button
                        type="button"
                        id="use-scanned-file"
                        disabled
                    >
                        Gunakan Hasil Scan
                    </button>

                </div>

                <div class="uf-scanner-preview">

                    <div class="uf-scanner-preview-header">
                        <strong>Halaman yang Dipindai</strong>
                        <span id="scanner-page-count">0 halaman</span>
                    </div>

                    <div
                        id="scanner-preview-list"
                        class="uf-scanner-preview-list"
                    ></div>

                </div>

            </div>
        </div>
    `;

    document.body.appendChild(modal);

    const video = modal.querySelector('#scanner-video');
    const placeholder = modal.querySelector('#scanner-placeholder');

    const startCameraButton = modal.querySelector('#start-camera');
    const capturePageButton = modal.querySelector('#capture-page');
    const closeScannerButton = modal.querySelector('#close-scanner');
    const useScannedFileButton = modal.querySelector('#use-scanned-file');

    const scannerMessage = modal.querySelector('#scanner-message');
    const previewList = modal.querySelector('#scanner-preview-list');
    const pageCount = modal.querySelector('#scanner-page-count');

    // ==========================================
    // STATUS PEMINDAI
    // ==========================================

    function setScannerMessage(message, type = 'info') {
        scannerMessage.textContent = message;
        scannerMessage.dataset.type = type;
    }

    function updatePageCount() {
        pageCount.textContent = scannedPages.length + ' halaman';

        useScannedFileButton.disabled =
            scannedPages.length === 0 || isCreatingPdf;
    }

    function updateCameraButtons() {
        const cameraReady =
            cameraStream !== null &&
            video.readyState >= HTMLMediaElement.HAVE_CURRENT_DATA;

        capturePageButton.disabled =
            !cameraReady || isCapturing || isCreatingPdf;

        startCameraButton.disabled =
            cameraStream !== null || isCreatingPdf;
    }

    // ==========================================
    // KAMERA
    // ==========================================

    function stopCamera() {
        if (cameraStream) {
            cameraStream.getTracks().forEach(function (track) {
                track.stop();
            });

            cameraStream = null;
        }

        video.pause();
        video.srcObject = null;
        video.hidden = true;

        placeholder.hidden = false;

        capturePageButton.disabled = true;
        startCameraButton.disabled = false;
    }

    async function startCamera() {
        if (!navigator.mediaDevices?.getUserMedia) {
            setScannerMessage(
                'Browser tidak mendukung kamera. Gunakan localhost atau HTTPS.',
                'error'
            );

            return;
        }

        try {
            startCameraButton.disabled = true;

            setScannerMessage('Menghubungkan ke kamera...');

            // Mencoba kamera belakang terlebih dahulu.
            // Jika tidak tersedia, gunakan kamera default.
            let stream;

            try {
                stream = await navigator.mediaDevices.getUserMedia({
                    video: {
                        facingMode: { ideal: 'environment' },
                        width: { ideal: 1600 },
                        height: { ideal: 1200 }
                    },
                    audio: false
                });
            } catch (firstError) {
                if (
                    firstError.name === 'NotAllowedError' ||
                    firstError.name === 'PermissionDeniedError'
                ) {
                    throw firstError;
                }

                stream = await navigator.mediaDevices.getUserMedia({
                    video: true,
                    audio: false
                });
            }

            if (modal.hidden) {
                stream.getTracks().forEach(track => track.stop());
                return;
            }

            cameraStream = stream;

            video.srcObject = cameraStream;

            // Mencegah elemen video ditampilkan terbalik oleh CSS.
            video.style.transform = 'none';

            video.hidden = false;

            await video.play();

            placeholder.hidden = true;

            // Tunggu sampai ukuran video tersedia.
            if (!video.videoWidth) {
                await new Promise(function (resolve) {
                    video.addEventListener('loadedmetadata', resolve, {
                        once: true
                    });
                });
            }

            capturePageButton.disabled = false;
            startCameraButton.disabled = true;

            setScannerMessage(
                'Kamera aktif. Arahkan kamera ke halaman dokumen.'
            );

        } catch (error) {
            stopCamera();

            let message = 'Tidak dapat mengaktifkan kamera.';

            if (
                error.name === 'NotAllowedError' ||
                error.name === 'PermissionDeniedError'
            ) {
                message =
                    'Izin kamera ditolak. Izinkan kamera melalui pengaturan browser.';
            } else if (
                error.name === 'NotFoundError' ||
                error.name === 'DevicesNotFoundError'
            ) {
                message =
                    'Kamera tidak ditemukan. Pastikan perangkat memiliki kamera.';
            } else if (error.name === 'NotReadableError') {
                message =
                    'Kamera sedang digunakan aplikasi lain. Tutup aplikasi yang menggunakan kamera.';
            } else if (error.name === 'OverconstrainedError') {
                message =
                    'Pengaturan kamera tidak didukung perangkat.';
            } else if (error.name === 'SecurityError') {
                message =
                    'Akses kamera diblokir. Gunakan localhost atau HTTPS.';
            }

            setScannerMessage(message, 'error');

            console.error('Kesalahan kamera:', error);
        }
    }

    startCameraButton.addEventListener('click', startCamera);

    // ==========================================
    // BUKA DAN TUTUP PEMINDAI
    // ==========================================

    function revokePreviewUrls() {
        previewList.querySelectorAll('img').forEach(function (image) {
            if (image.dataset.url) {
                URL.revokeObjectURL(image.dataset.url);
            }
        });
    }

    function resetScanner() {
        stopCamera();

        revokePreviewUrls();

        scannedPages = [];
        previewList.innerHTML = '';

        isCapturing = false;
        isCreatingPdf = false;

        updatePageCount();

        setScannerMessage(
            'Aktifkan kamera untuk mulai memindai.'
        );
    }

    function openScanner() {
        resetScanner();

        modal.hidden = false;
        document.body.style.overflow = 'hidden';
    }

    function closeScanner() {
        stopCamera();

        modal.hidden = true;
        document.body.style.overflow = '';
    }

    openScannerButton.addEventListener('click', openScanner);

    closeScannerButton.addEventListener('click', closeScanner);

    modal.addEventListener('click', function (event) {
        if (event.target === modal) {
            closeScanner();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !modal.hidden) {
            closeScanner();
        }
    });

    // ==========================================
    // AMBIL HALAMAN
    // ==========================================

    function capturePage() {
        if (
            !cameraStream ||
            !video.videoWidth ||
            !video.videoHeight ||
            isCapturing
        ) {
            setScannerMessage(
                'Aktifkan kamera terlebih dahulu sebelum mengambil halaman.',
                'error'
            );

            return;
        }

        isCapturing = true;
        capturePageButton.disabled = true;

        const canvas = document.createElement('canvas');

        // Mengurangi resolusi agar ukuran PDF tidak terlalu besar.
        const originalWidth = video.videoWidth;
        const originalHeight = video.videoHeight;
        const maxWidth = 1600;

        const scale = Math.min(1, maxWidth / originalWidth);

        canvas.width = Math.round(originalWidth * scale);
        canvas.height = Math.round(originalHeight * scale);

        const context = canvas.getContext('2d');

        if (!context) {
            isCapturing = false;
            updateCameraButtons();

            setScannerMessage(
                'Tidak dapat memproses gambar dari kamera.',
                'error'
            );

            return;
        }

        context.drawImage(
            video,
            0,
            0,
            canvas.width,
            canvas.height
        );

        canvas.toBlob(function (blob) {
            isCapturing = false;

            if (!blob) {
                updateCameraButtons();

                setScannerMessage(
                    'Gagal mengambil halaman. Silakan coba lagi.',
                    'error'
                );

                return;
            }

            scannedPages.push(blob);

            addPreview(blob, scannedPages.length);

            updatePageCount();
            updateCameraButtons();

            setScannerMessage(
                'Halaman ' + scannedPages.length +
                ' berhasil dipindai. Kamu dapat mengambil halaman berikutnya.',
                'success'
            );

        }, 'image/jpeg', 0.75);
    }

    capturePageButton.addEventListener('click', capturePage);

    // ==========================================
    // PRATINJAU HALAMAN
    // ==========================================

    function addPreview(blob, number) {
        const wrapper = document.createElement('div');

        wrapper.className = 'uf-scanner-preview-item';

        const image = document.createElement('img');
        const imageUrl = URL.createObjectURL(blob);

        image.src = imageUrl;
        image.dataset.url = imageUrl;
        image.alt = 'Hasil scan halaman ' + number;

        const info = document.createElement('div');
        info.className = 'uf-scanner-preview-info';

        const title = document.createElement('strong');
        title.textContent = 'Halaman ' + number;

        const removeButton = document.createElement('button');

        removeButton.type = 'button';
        removeButton.textContent = 'Hapus';

        removeButton.addEventListener('click', function () {
            const index = scannedPages.indexOf(blob);

            if (index !== -1) {
                scannedPages.splice(index, 1);
            }

            URL.revokeObjectURL(imageUrl);

            wrapper.remove();

            refreshPreviewNumbers();
            updatePageCount();

            setScannerMessage('Halaman berhasil dihapus.');
        });

        info.appendChild(title);
        info.appendChild(removeButton);

        wrapper.appendChild(image);
        wrapper.appendChild(info);

        previewList.appendChild(wrapper);
    }

    function refreshPreviewNumbers() {
        const items = previewList.querySelectorAll(
            '.uf-scanner-preview-item'
        );

        items.forEach(function (item, index) {
            const title = item.querySelector('strong');
            const image = item.querySelector('img');

            if (title) {
                title.textContent = 'Halaman ' + (index + 1);
            }

            if (image) {
                image.alt = 'Hasil scan halaman ' + (index + 1);
            }
        });
    }

    // ==========================================
    // MEMBUAT PDF
    // ==========================================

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

        const pageWidth = 595.28;
        const pageHeight = 841.89;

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
                    pageWidth + ' ' + pageHeight + ']' +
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

    // ==========================================
    // GUNAKAN HASIL SCAN
    // ==========================================

    async function useScannedFile() {
        if (scannedPages.length === 0 || isCreatingPdf) {
            setScannerMessage(
                'Ambil minimal satu halaman terlebih dahulu.',
                'error'
            );

            return;
        }

        isCreatingPdf = true;

        useScannedFileButton.disabled = true;
        capturePageButton.disabled = true;
        startCameraButton.disabled = true;

        try {
            setScannerMessage(
                'Sedang menggabungkan ' +
                scannedPages.length +
                ' halaman menjadi PDF...'
            );

            const pdfBlob = await createPdf();

            const fileName =
                'hasil-scan-' +
                new Date().toISOString().replace(/[:.]/g, '-') +
                '.pdf';

            const pdfFile = new File(
                [pdfBlob],
                fileName,
                {
                    type: 'application/pdf'
                }
            );

            if (!validateFile(pdfFile)) {
                isCreatingPdf = false;

                updatePageCount();
                updateCameraButtons();

                setScannerMessage(
                    'PDF melebihi batas maksimal ' +
                    maxSizeMB +
                    ' MB. Kurangi jumlah halaman atau pindai ulang dengan lebih sedikit halaman.',
                    'error'
                );

                return;
            }

            const transfer = new DataTransfer();

            transfer.items.add(pdfFile);

            fileInput.files = transfer.files;

            fileInput.dispatchEvent(
                new Event('change', {
                    bubbles: true
                })
            );

            showSelectedFile(pdfFile);

            closeScanner();

            showMessage(
                'Hasil scan berhasil dibuat dan dimasukkan ke formulir.',
                'success'
            );

        } catch (error) {
            console.error('Kesalahan pembuatan PDF:', error);

            isCreatingPdf = false;

            updatePageCount();
            updateCameraButtons();

            setScannerMessage(
                'Gagal membuat PDF. Silakan coba kembali.',
                'error'
            );
        }
    }

    useScannedFileButton.addEventListener(
        'click',
        useScannedFile
    );

    // ==========================================
    // BERSIHKAN KAMERA
    // ==========================================

    window.addEventListener('pagehide', function () {
        stopCamera();
    });
});