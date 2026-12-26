/**
 * Image zoom overlay (issue #424).
 * Loaded by the ref/image plugin (kona3engine/plugins/ref.inc.php) the first
 * time a zoomable image is rendered. Button labels are provided via
 * window.KONA3_ZOOM_LABELS ({download, close}) set by an inline script.
 */
(() => {
    // このファイルは <head> で読み込まれ、ラベルは本文中のインラインスクリプトで後から設定される。
    // そのため読み込み時に確定させず、表示する時点で参照する。
    const getLabel = (key) => {
        const defaults = { download: 'Download', close: 'Close' };
        return (window.KONA3_ZOOM_LABELS || {})[key] || defaults[key];
    };
    let overlay = null;
    let lastTrigger = null; // 開くきっかけになったリンク。閉じたらフォーカスを戻す
    let prevOverflow = '';
    let zoomHistoryActive = false; // 自分が積んだ履歴が未消費
    let closingViaHistory = false; // history.back() 実行済みで popstate 待ち
    let fallbackTimer = null;
    const closeOverlay = () => {
        if (fallbackTimer) { clearTimeout(fallbackTimer); fallbackTimer = null; }
        if (overlay) {
            overlay.remove(); overlay = null;
            document.body.style.overflow = prevOverflow;
            if (lastTrigger && document.contains(lastTrigger)) {
                try { lastTrigger.focus({ preventScroll: true }); } catch (e) { /* 戻せなくてもよい */ }
            }
            lastTrigger = null;
        }
        document.removeEventListener('keydown', onKey);
        zoomHistoryActive = false;
        closingViaHistory = false;
    };
    // UI操作で閉じる入口。履歴を積んでいれば history.back() で消費し、popstate 側で閉じる
    const closeFromUI = () => {
        if (!overlay) { return; }
        if (!zoomHistoryActive) { closeOverlay(); return; }
        if (closingViaHistory) { return; }
        closingViaHistory = true;
        try { history.back(); } catch (e) { closeOverlay(); return; }
        // popstate が来ない環境への保険
        fallbackTimer = setTimeout(closeOverlay, 500);
    };
    const onKey = (e) => { if (e.key === 'Escape') { closeFromUI(); } };
    window.addEventListener('popstate', () => {
        if (overlay) { closeOverlay(); }
    });
    const fileName = (src) => {
        let name = '';
        let decoded = false; // searchParams 経由の値はデコード済みなので二重デコードしない
        try {
            const u = new URL(src, location.href);
            const f = u.searchParams.get('f');
            if (f) {
                name = f;
                decoded = true;
            } else {
                // index.php?dir/photo.jpg&data のようにクエリのキー自体が
                // ファイルパスの形式になっている場合も拾う
                for (const k of u.searchParams.keys()) {
                    if (k.indexOf('/') >= 0 || /\.(jpe?g|png|gif|ico|svg|webp)$/i.test(k)) { name = k; decoded = true; break; }
                }
                if (!name) { name = u.pathname; }
            }
        } catch (e) {
            name = src.split('#')[0].split('?')[0];
        }
        name = name.split('/').pop() || name;
        if (!decoded) {
            try { name = decodeURIComponent(name); } catch (e) { /* そのまま */ }
        }
        return name || src;
    };
    const findCaption = (a) => {
        // プラグイン出力の構造 (外側divの直下に .memo がある) に限定して拾い、
        // 祖先の内側にある無関係な .memo を誤って拾わないようにする
        let n = a.parentElement;
        for (let i = 0; i < 4 && n; i++, n = n.parentElement) {
            if (n.querySelectorAll('a.kona3-image-zoom').length > 1) { return ''; }
            for (const c of n.children) {
                if (c.classList && c.classList.contains('memo')) {
                    return (c.textContent || '').trim();
                }
            }
        }
        return '';
    };
    const mkClose = () => {
        const cl = document.createElement('button');
        cl.type = 'button';
        cl.className = 'kona3-zoom-close';
        cl.setAttribute('aria-label', getLabel('close'));
        cl.title = getLabel('close');
        cl.innerHTML = '<svg viewBox="0 0 20 20" fill="none" stroke-width="2" stroke-linecap="round"><line x1="4" y1="4" x2="16" y2="16"/><line x1="16" y1="4" x2="4" y2="16"/></svg>';
        cl.addEventListener('click', closeFromUI);
        return cl;
    };
    const open = (src, caption, trigger) => {
        if (overlay) { return; }
        lastTrigger = trigger || null;
        overlay = document.createElement('div');
        overlay.id = 'kona3-image-zoom-overlay';
        const card = document.createElement('div');
        card.className = 'kona3-zoom-card';
        const header = document.createElement('div');
        header.className = 'kona3-zoom-header';
        const title = document.createElement('div');
        title.className = 'kona3-zoom-title';
        title.textContent = fileName(src);
        const closeBtn = mkClose();
        header.append(title, closeBtn);
        const body = document.createElement('div');
        body.className = 'kona3-zoom-body';
        const img = document.createElement('img');
        img.src = src;
        body.appendChild(img);
        const footer = document.createElement('div');
        footer.className = 'kona3-zoom-footer';
        if (caption) {
            const cap = document.createElement('div');
            cap.className = 'kona3-zoom-caption';
            cap.textContent = caption;
            footer.appendChild(cap);
        }
        const actions = document.createElement('div');
        actions.className = 'kona3-zoom-actions';
        const dl = document.createElement('a');
        dl.href = src;
        dl.download = '';
        dl.target = '_blank';
        dl.rel = 'noopener';
        dl.textContent = getLabel('download');
        const cl2 = document.createElement('button');
        cl2.type = 'button';
        cl2.className = 'kona3-zoom-text';
        cl2.textContent = getLabel('close');
        cl2.addEventListener('click', closeFromUI);
        actions.append(dl, cl2);
        footer.appendChild(actions);
        card.append(header, body, footer);
        overlay.appendChild(card);
        // 背景クリックで閉じる(カード内は閉じない)
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) { closeFromUI(); }
        });
        // 下スワイプで閉じる
        let sx = 0, sy = 0;
        card.addEventListener('touchstart', (e) => {
            sx = e.touches[0].clientX; sy = e.touches[0].clientY;
        }, { passive: true });
        card.addEventListener('touchend', (e) => {
            const t = e.changedTouches[0];
            const dx = t.clientX - sx, dy = t.clientY - sy;
            if (dy >= 80 && Math.abs(dy) > Math.abs(dx)) { closeFromUI(); }
        }, { passive: true });
        prevOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        document.body.appendChild(overlay);
        document.addEventListener('keydown', onKey);
        // キーボード操作でも閉じられるよう、開いたら閉じるボタンへフォーカスする
        try { closeBtn.focus({ preventScroll: true }); } catch (e) { closeBtn.focus(); }
        // 戻るボタンで閉じられるよう履歴を1つ積む
        try {
            history.pushState({ kona3ImageZoom: true }, '', location.href);
            zoomHistoryActive = true;
        } catch (e) {
            zoomHistoryActive = false;
        }
    };
    document.addEventListener('click', (e) => {
        const a = e.target.closest && e.target.closest('a.kona3-image-zoom');
        if (!a) { return; }
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) { return; }
        e.preventDefault();
        open(a.href, findCaption(a), a);
    });
})();
