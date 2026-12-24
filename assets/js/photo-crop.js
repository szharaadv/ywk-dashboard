/* Pengatur foto event: geser & zoom, hasilnya selalu 16:9 (1280x720 JPG) agar pas di kotak dashboard. */
function setupPhotoCrop({ input, preview, button, existing }) {
    const OUT_W = 1280, OUT_H = 720, MAX_ZOOM = 5;

    document.head.insertAdjacentHTML('beforeend', `<style>
        .pc-overlay { position:fixed; inset:0; z-index:1000; background:rgba(0,0,0,.6); display:none; align-items:center; justify-content:center; padding:16px; }
        .pc-overlay.open { display:flex; }
        .pc-box { background:#fff; border-radius:12px; padding:18px; width:min(600px, 100%, calc((100vh - 200px) * 16 / 9)); min-width:280px; }
        .pc-title { font-size:14px; font-weight:700; color:#1a1a1a; }
        .pc-hint { font-size:12px; color:#6b7280; margin:2px 0 12px; }
        .pc-frame { position:relative; width:100%; aspect-ratio:16/9; overflow:hidden; border-radius:8px; background:#222; cursor:grab; touch-action:none; user-select:none; }
        .pc-frame:active { cursor:grabbing; }
        .pc-frame img { position:absolute; left:0; top:0; max-width:none; transform-origin:0 0; pointer-events:none; }
        .pc-zoom { display:flex; align-items:center; gap:10px; margin:14px 0; font-size:12px; color:#374151; }
        .pc-zoom input { flex:1; accent-color:#D0021B; }
        .pc-actions { display:flex; justify-content:flex-end; gap:10px; }
        .pc-actions button { border-radius:8px; padding:9px 20px; font-size:13px; cursor:pointer; border:1px solid #e5e7eb; background:#fff; color:#6b7280; }
        .pc-actions .pc-ok { background:#D0021B; border-color:#D0021B; color:#fff; font-weight:600; }
    </style>`);

    const overlay = document.createElement('div');
    overlay.className = 'pc-overlay';
    overlay.innerHTML = `
        <div class="pc-box" role="dialog" aria-modal="true" aria-label="Adjust Photo">
            <div class="pc-title">Adjust Photo</div>
            <div class="pc-hint">Drag the photo and set the zoom. What you see in this box is what the dashboard will show.</div>
            <div class="pc-frame"></div>
            <label class="pc-zoom">Zoom <input type="range" min="1" max="${MAX_ZOOM}" step="0.01" value="1"></label>
            <div class="pc-actions">
                <button type="button" class="pc-cancel">Cancel</button>
                <button type="button" class="pc-ok">Use This Photo</button>
            </div>
        </div>`;
    document.body.appendChild(overlay);

    const frame = overlay.querySelector('.pc-frame');
    const range = overlay.querySelector('.pc-zoom input');
    const okBtn = overlay.querySelector('.pc-ok');

    let img = null;                        // foto yang sedang diatur
    let zoom = 1, cx = 0, cy = 0;          // titik tengah kotak, dalam piksel foto asli
    let accepted = null;                   // { img, zoom, cx, cy, file } terakhir yang dipakai

    const clamp = (v, a, b) => Math.min(Math.max(v, a), b);

    // Ukuran area foto yang terlihat; pada zoom 1 foto pas menutup seluruh kotak
    function view() {
        const w = Math.min(img.naturalWidth, img.naturalHeight * OUT_W / OUT_H) / zoom;
        return { w, h: w * OUT_H / OUT_W };
    }

    function draw() {
        const v = view();
        cx = clamp(cx, v.w / 2, img.naturalWidth  - v.w / 2);
        cy = clamp(cy, v.h / 2, img.naturalHeight - v.h / 2);
        const s = frame.clientWidth / v.w;
        img.style.transform = `translate(${-(cx - v.w / 2) * s}px, ${-(cy - v.h / 2) * s}px) scale(${s})`;
        range.value = zoom;
    }

    function open(image, state) {
        img  = image;
        zoom = state?.zoom ?? 1;
        cx   = state?.cx ?? img.naturalWidth / 2;
        cy   = state?.cy ?? img.naturalHeight / 2;
        frame.replaceChildren(img);
        overlay.classList.add('open');
        draw();
        okBtn.focus();
    }

    function setFile(file) {
        const dt = new DataTransfer();
        if (file) dt.items.add(file);
        input.files = dt.files;
    }

    function cancel() {
        overlay.classList.remove('open');
        setFile(accepted?.file);           // kembali ke pilihan sebelumnya
    }

    function load(src) {
        const image = new Image();
        image.alt = '';
        image.draggable = false;
        image.onload  = () => open(image);
        image.onerror = () => { setFile(accepted?.file); alert('This photo cannot be opened. Please use a JPG or PNG file.'); };
        image.src = src;
    }

    input.addEventListener('change', () => {
        if (input.files[0]) load(URL.createObjectURL(input.files[0]));
        else setFile(accepted?.file);
    });

    button.addEventListener('click', () => accepted ? open(accepted.img, accepted) : load(existing));
    button.style.display = existing ? '' : 'none';

    range.addEventListener('input', () => { zoom = +range.value; draw(); });
    frame.addEventListener('wheel', e => {
        e.preventDefault();
        zoom = clamp(zoom * (e.deltaY < 0 ? 1.1 : 1 / 1.1), 1, MAX_ZOOM);
        draw();
    }, { passive: false });

    let drag = null;
    frame.addEventListener('pointerdown', e => { drag = { x: e.clientX, y: e.clientY }; frame.setPointerCapture(e.pointerId); });
    frame.addEventListener('pointermove', e => {
        if (!drag) return;
        const k = view().w / frame.clientWidth;
        cx -= (e.clientX - drag.x) * k;
        cy -= (e.clientY - drag.y) * k;
        drag = { x: e.clientX, y: e.clientY };
        draw();
    });
    ['pointerup', 'pointercancel'].forEach(t => frame.addEventListener(t, () => { drag = null; }));

    window.addEventListener('resize', () => { if (overlay.classList.contains('open')) draw(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && overlay.classList.contains('open')) cancel(); });
    overlay.querySelector('.pc-cancel').addEventListener('click', cancel);

    okBtn.addEventListener('click', () => {
        const v = view();
        const canvas = document.createElement('canvas');
        canvas.width = OUT_W;
        canvas.height = OUT_H;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';            // PNG transparan
        ctx.fillRect(0, 0, OUT_W, OUT_H);
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(img, cx - v.w / 2, cy - v.h / 2, v.w, v.h, 0, 0, OUT_W, OUT_H);
        canvas.toBlob(blob => {
            if (!blob) { alert('Failed to process the photo. Please try another one.'); return; }
            const file = new File([blob], 'event.jpg', { type: 'image/jpeg' });
            accepted = { img, zoom, cx, cy, file };
            setFile(file);
            preview.src = URL.createObjectURL(blob);
            preview.style.display = 'block';
            button.style.display = '';
            overlay.classList.remove('open');
        }, 'image/jpeg', 0.9);
    });
}
