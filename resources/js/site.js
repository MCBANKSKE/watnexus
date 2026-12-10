/**
 * Public website + documentation behaviour.
 * The three.js hero is loaded lazily so docs pages stay light.
 */

// ---------- Theme ----------
const root = document.documentElement;
const storedTheme = (() => { try { return localStorage.getItem('wn-theme'); } catch { return null; } })();
if (storedTheme) root.dataset.theme = storedTheme;

document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
        const isDark = root.dataset.theme
            ? root.dataset.theme === 'dark'
            : window.matchMedia('(prefers-color-scheme: dark)').matches;
        root.dataset.theme = isDark ? 'light' : 'dark';
        try { localStorage.setItem('wn-theme', root.dataset.theme); } catch { /* private mode */ }
    });
});

// ---------- Mobile navigation ----------
document.querySelectorAll('[data-nav-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
        const open = document.body.classList.toggle('nav-open');
        button.setAttribute('aria-expanded', String(open));
    });
});

// ---------- Sticky header shadow ----------
const header = document.querySelector('.site-header');
if (header) {
    const onScroll = () => header.classList.toggle('is-scrolled', window.scrollY > 8);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
}

// ---------- Reveal on scroll ----------
const revealables = document.querySelectorAll('[data-reveal]');
if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.12 });
    revealables.forEach((el) => observer.observe(el));
} else {
    revealables.forEach((el) => el.classList.add('is-visible'));
}

// ---------- 3D tilt cards ----------
if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches && window.matchMedia('(hover: hover)').matches) {
    document.querySelectorAll('[data-tilt]').forEach((card) => {
        card.addEventListener('pointermove', (event) => {
            const rect = card.getBoundingClientRect();
            const x = (event.clientX - rect.left) / rect.width - 0.5;
            const y = (event.clientY - rect.top) / rect.height - 0.5;
            card.style.transform = `perspective(900px) rotateX(${(-y * 8).toFixed(2)}deg) rotateY(${(x * 10).toFixed(2)}deg) translateZ(0)`;
            card.style.setProperty('--glow-x', `${(x + 0.5) * 100}%`);
            card.style.setProperty('--glow-y', `${(y + 0.5) * 100}%`);
        });
        card.addEventListener('pointerleave', () => { card.style.transform = ''; });
    });
}

// ---------- Hero 3D scene ----------
const heroCanvas = document.querySelector('[data-hero-3d] canvas');
if (heroCanvas) {
    import('./site/hero-scene.js')
        .then(({ mountHeroScene }) => mountHeroScene(heroCanvas))
        .catch(() => heroCanvas.closest('[data-hero-3d]')?.classList.add('no-webgl'));
}

// ---------- Code tabs (home page) ----------
document.querySelectorAll('[data-tabs]').forEach((tabs) => {
    const buttons = tabs.querySelectorAll('[data-tab]');
    buttons.forEach((button) => button.addEventListener('click', () => {
        buttons.forEach((b) => b.setAttribute('aria-selected', String(b === button)));
        tabs.querySelectorAll('[data-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.panel !== button.dataset.tab;
        });
    }));
});

// ---------- Copy buttons on code blocks ----------
document.querySelectorAll('.prose pre, .code-window pre').forEach((pre) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'copy-button';
    button.textContent = 'Copy';
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(pre.innerText.replace(/\nCopy$/, ''));
            button.textContent = 'Copied';
        } catch {
            button.textContent = 'Press Ctrl+C';
        }
        setTimeout(() => { button.textContent = 'Copy'; }, 1600);
    });
    pre.appendChild(button);
});

// ---------- Docs sidebar search ----------
const docsSearch = document.querySelector('[data-docs-search]');
if (docsSearch) {
    docsSearch.addEventListener('input', () => {
        const term = docsSearch.value.trim().toLowerCase();
        document.querySelectorAll('[data-docs-nav] li').forEach((item) => {
            const text = (item.textContent + ' ' + (item.dataset.keywords || '')).toLowerCase();
            item.hidden = term !== '' && !text.includes(term);
        });
        document.querySelectorAll('[data-docs-nav] [data-group]').forEach((group) => {
            group.hidden = [...group.querySelectorAll('li')].every((li) => li.hidden);
        });
    });
}

// ---------- Docs "on this page" active heading ----------
const tocLinks = document.querySelectorAll('[data-toc] a');
if (tocLinks.length && 'IntersectionObserver' in window) {
    const map = new Map([...tocLinks].map((a) => [a.getAttribute('href').slice(1), a]));
    const headingObserver = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                tocLinks.forEach((a) => a.classList.remove('is-active'));
                map.get(entry.target.id)?.classList.add('is-active');
            }
        });
    }, { rootMargin: '0px 0px -70% 0px' });
    map.forEach((_, id) => { const el = document.getElementById(id); if (el) headingObserver.observe(el); });
}

// ---------- Password show / hide ----------
document.querySelectorAll('.pw-toggle').forEach((button) => {
    button.addEventListener('click', () => {
        const input = button.parentElement.querySelector('input');
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(show));
        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
});

// ---------- Logo upload preview ----------
document.querySelectorAll('[data-dropzone]').forEach((zone) => {
    const input = zone.querySelector('input[type=file]');
    const preview = zone.querySelector('.dropzone__preview');
    const title = zone.querySelector('b');
    const original = preview.innerHTML;

    input.addEventListener('change', () => {
        const file = input.files && input.files[0];
        if (!file) {
            preview.innerHTML = original;
            return;
        }
        const img = document.createElement('img');
        img.alt = '';
        img.src = URL.createObjectURL(file);
        preview.replaceChildren(img);
        title.textContent = file.name;
    });
    ['dragenter', 'dragover'].forEach((e) => zone.addEventListener(e, () => zone.classList.add('is-dragging')));
    ['dragleave', 'drop'].forEach((e) => zone.addEventListener(e, () => zone.classList.remove('is-dragging')));
});

// ---------- WhatsApp cost calculator ----------
document.querySelectorAll('[data-cost-calc]').forEach((calc) => {
    const kes = parseFloat(calc.dataset.kes || '0');
    const inputs = calc.querySelectorAll('input[data-rate]');
    const usdOut = calc.querySelector('[data-total-usd]');
    const kesOut = calc.querySelector('[data-total-kes]');
    const update = () => {
        let total = 0;
        inputs.forEach((input) => {
            total += Math.max(0, parseFloat(input.value) || 0) * parseFloat(input.dataset.rate || '0');
        });
        usdOut.textContent = '$' + total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        if (kesOut) kesOut.textContent = '≈ KES ' + Math.round(total * kes).toLocaleString('en-US');
    };
    inputs.forEach((input) => input.addEventListener('input', update));
    update();
});
