const focusableSelector = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
].join(',');

const createFocusTrap = (container, initialFocus = null) => {
    const previouslyFocused = document.activeElement;

    const onKeydown = (event) => {
        if (event.key !== 'Tab') {
            return;
        }

        const nodes = Array.from(container.querySelectorAll(focusableSelector))
            .filter((node) => node.offsetParent !== null);

        if (nodes.length === 0) {
            return;
        }

        const first = nodes[0];
        const last = nodes[nodes.length - 1];

        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    };

    container.addEventListener('keydown', onKeydown);
    (initialFocus || container.querySelector(focusableSelector))?.focus();

    return () => {
        container.removeEventListener('keydown', onKeydown);
        previouslyFocused?.focus?.();
    };
};

window.createFocusTrap = createFocusTrap;

const isReducedMotionActive = () =>
    Boolean(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) ||
    document.documentElement.classList.contains('a11y-no-motion');

const initNavigation = () => {
    const navGroups = document.querySelectorAll('[data-nav-group]');
    const closeAllSubmenus = () => {
        navGroups.forEach((group) => {
            const btn = group.querySelector('[data-nav-trigger]');
            const submenu = group.querySelector('[data-nav-submenu]');
            if (btn && submenu) {
                btn.setAttribute('aria-expanded', 'false');
                submenu.hidden = true;
            }
        });
    };

    navGroups.forEach((group) => {
        const btn = group.querySelector('[data-nav-trigger]');
        const submenu = group.querySelector('[data-nav-submenu]');
        if (!btn || !submenu) {
            return;
        }

        btn.addEventListener('click', (event) => {
            event.stopPropagation();
            const isCurrentlyOpen = !submenu.hidden;
            closeAllSubmenus();
            if (!isCurrentlyOpen) {
                submenu.hidden = false;
                btn.setAttribute('aria-expanded', 'true');
            }
        });
    });

    document.addEventListener('click', (event) => {
        if (!event.target.closest?.('[data-nav-group]')) {
            closeAllSubmenus();
        }
    });

    const mobileOpen = document.getElementById('mobile-menu-open');
    const mobileClose = document.getElementById('mobile-menu-close');
    const mobileDrawer = document.getElementById('mobile-nav-drawer');
    const mobileNavContent = document.getElementById('mobile-nav-content');
    const desktopNav = document.getElementById('desktop-primary-nav');
    let drawerRelease = null;

    const copyLinkAttributes = (source, target) => {
        target.setAttribute('href', source.getAttribute('href') || '#');
        const tgt = source.getAttribute('target');
        const rel = source.getAttribute('rel');
        if (tgt) {
            target.setAttribute('target', tgt);
        }
        if (rel) {
            target.setAttribute('rel', rel);
        }
        target.textContent = (source.textContent || '').trim();
    };

    const hydrateMobileNav = () => {
        if (!mobileNavContent || mobileNavContent.dataset.hydrated || !desktopNav) {
            return;
        }

        const frag = document.createDocumentFragment();
        desktopNav.querySelectorAll('[data-nav-group]').forEach((group) => {
            const wrapper = document.createElement('div');
            wrapper.className = 'border-b border-hairline pb-3';

            const trigger = group.querySelector('[data-nav-trigger]');
            const submenu = group.querySelector('[data-nav-submenu]');

            if (trigger && submenu) {
                const titleEl = document.createElement('p');
                titleEl.className = 'font-serif text-sm font-bold text-primary-deep';
                const labelSpan = trigger.querySelector('span');
                titleEl.textContent = ((labelSpan ? labelSpan.textContent : trigger.textContent) || '').trim();
                wrapper.appendChild(titleEl);

                const childList = document.createElement('ul');
                childList.className = 'mt-2 space-y-1';
                let lastLi = null;

                Array.from(submenu.children).forEach((el) => {
                    if (el.tagName === 'P') {
                        const li = document.createElement('li');
                        const span = document.createElement('span');
                        span.className = 'block px-2 py-2 text-xs font-bold text-ink-muted uppercase';
                        span.textContent = (el.textContent || '').trim();
                        li.appendChild(span);
                        childList.appendChild(li);
                        lastLi = li;
                    } else if (el.tagName === 'A') {
                        const li = document.createElement('li');
                        const link = document.createElement('a');
                        link.className = 'flex min-h-11 items-center rounded px-2 text-xs font-medium text-ink hover:bg-primary-soft hover:text-primary';
                        copyLinkAttributes(el, link);
                        li.appendChild(link);
                        childList.appendChild(li);
                        lastLi = li;
                    } else if (el.tagName === 'UL') {
                        const grandList = document.createElement('ul');
                        grandList.className = 'border-s-2 border-hairline ps-3 ml-2 space-y-1';
                        el.querySelectorAll('a').forEach((gAnchor) => {
                            const gLi = document.createElement('li');
                            const gLink = document.createElement('a');
                            gLink.className = 'flex min-h-11 items-center rounded px-2 text-xs text-ink-body hover:bg-primary-soft hover:text-primary';
                            copyLinkAttributes(gAnchor, gLink);
                            gLi.appendChild(gLink);
                            grandList.appendChild(gLi);
                        });
                        (lastLi || childList).appendChild(grandList);
                    }
                });

                wrapper.appendChild(childList);
            } else {
                const direct = group.querySelector('a');
                if (direct) {
                    const link = document.createElement('a');
                    link.className = 'flex min-h-11 items-center font-serif text-sm font-bold text-primary-deep hover:text-primary';
                    copyLinkAttributes(direct, link);
                    wrapper.appendChild(link);
                }
            }

            frag.appendChild(wrapper);
        });

        mobileNavContent.appendChild(frag);
        mobileNavContent.dataset.hydrated = '1';
    };

    const closeDrawer = (restoreFocus = false) => {
        if (!mobileDrawer || !mobileOpen || mobileDrawer.hidden) {
            return;
        }
        drawerRelease?.();
        drawerRelease = null;
        mobileDrawer.hidden = true;
        mobileOpen.setAttribute('aria-expanded', 'false');
        if (restoreFocus) {
            mobileOpen.focus();
        }
    };

    mobileOpen?.addEventListener('click', () => {
        if (!mobileDrawer) {
            return;
        }
        hydrateMobileNav();
        mobileDrawer.hidden = false;
        mobileOpen.setAttribute('aria-expanded', 'true');
        drawerRelease = createFocusTrap(mobileDrawer, mobileClose);
    });

    mobileClose?.addEventListener('click', () => closeDrawer(true));
    mobileDrawer?.addEventListener('click', (event) => {
        if (event.target === mobileDrawer) {
            closeDrawer(true);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeAllSubmenus();
            if (mobileDrawer && !mobileDrawer.hidden) {
                closeDrawer(true);
            }
        }
    });
};

const initPublicCommandSearch = () => {
    const modal = document.getElementById('public-search-modal');
    if (!modal) {
        return;
    }

    const input = document.getElementById('modal-search-input');
    const closeBtn = document.getElementById('public-search-close');
    const triggers = document.querySelectorAll('[data-open-public-search]');
    let releaseTrap = null;

    const openModal = () => {
        if (!modal.hidden) {
            return;
        }
        modal.hidden = false;
        triggers.forEach((btn) => btn.setAttribute('aria-expanded', 'true'));
        releaseTrap = createFocusTrap(modal, input);
    };

    const closeModal = (restoreFocus = true) => {
        if (modal.hidden) {
            return;
        }
        if (restoreFocus) {
            releaseTrap?.();
        }
        releaseTrap = null;
        modal.hidden = true;
        triggers.forEach((btn) => btn.setAttribute('aria-expanded', 'false'));
    };

    triggers.forEach((btn) => {
        btn.addEventListener('click', openModal);
    });

    closeBtn?.addEventListener('click', () => closeModal(true));
    modal.addEventListener('click', (event) => {
        if (event.target === modal) {
            closeModal(true);
        }
    });

    document.addEventListener('keydown', (event) => {
        const tag = (event.target?.tagName || '').toLowerCase();
        const isTyping = tag === 'input' || tag === 'textarea' || tag === 'select' || event.target?.isContentEditable;

        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k' && !isTyping) {
            event.preventDefault();
            openModal();
        } else if (event.key === 'Escape' && !modal.hidden) {
            closeModal(true);
        }
    });
};

const initScrollReveal = () => {
    const revealItems = Array.from(document.querySelectorAll('.pub-reveal'));

    if (!isReducedMotionActive() && 'IntersectionObserver' in window && revealItems.length > 0) {
        document.documentElement.classList.add('pub-motion-ready');
        const initialized = new WeakSet();
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                const el = entry.target;
                if (entry.isIntersecting) {
                    el.classList.remove('is-pending');
                    el.classList.add('is-visible');
                    observer.unobserve(el);
                } else if (!initialized.has(el)) {
                    initialized.add(el);
                    if (entry.boundingClientRect.top > 0) {
                        el.classList.add('is-pending');
                    } else {
                        el.classList.add('is-visible');
                        observer.unobserve(el);
                    }
                }
            });
        }, { rootMargin: '0px 0px -32px 0px', threshold: 0.05 });

        revealItems.forEach((el) => observer.observe(el));
    } else {
        revealItems.forEach((el) => el.classList.add('is-visible'));
    }
};

const initLinkPrefetch = () => {
    const prefetched = new Set();
    const adminPrefix = document.body?.dataset?.adminPrefix || '';

    const canPrefetch = (anchor) => {
        if (!anchor || !anchor.href || anchor.target === '_blank' || anchor.hasAttribute('download') || anchor.hasAttribute('data-no-prefetch')) {
            return false;
        }
        try {
            const u = new URL(anchor.href, window.location.origin);
            if (u.origin !== window.location.origin || u.href === window.location.href || u.hash) {
                return false;
            }
            if (adminPrefix !== '' && (u.pathname === adminPrefix || u.pathname.startsWith(`${adminPrefix}/`))) {
                return false;
            }
            if (u.pathname.startsWith('/setup') || u.pathname.startsWith('/storage') || u.pathname.startsWith('/login') || u.pathname.startsWith('/sitemap.xml')) {
                return false;
            }
            return !prefetched.has(u.href);
        } catch {
            return false;
        }
    };

    const triggerPrefetch = (href) => {
        if (prefetched.has(href) || prefetched.size > 20) {
            return;
        }
        prefetched.add(href);
        const link = document.createElement('link');
        link.rel = 'prefetch';
        link.href = href;
        link.as = 'document';
        document.head.appendChild(link);
    };

    let hoverTimer = null;
    document.addEventListener('mouseover', (e) => {
        const a = e.target.closest?.('a[href]');
        if (!canPrefetch(a)) {
            return;
        }
        clearTimeout(hoverTimer);
        hoverTimer = setTimeout(() => triggerPrefetch(a.href), 65);
    }, { passive: true });

    document.addEventListener('touchstart', (e) => {
        const a = e.target.closest?.('a[href]');
        if (canPrefetch(a)) {
            triggerPrefetch(a.href);
        }
    }, { passive: true });
};

const initAccessibilityWidget = () => {
    const STORAGE_KEY = 'satkercms_a11y_v1';
    const toggleBtn = document.getElementById('a11y-toggle-btn');
    const closeBtn = document.getElementById('a11y-close-btn');
    const panel = document.getElementById('a11y-panel');
    const scaleLabel = document.getElementById('a11y-scale-label');
    const ttsStatus = document.getElementById('a11y-tts-status');

    if (!toggleBtn || !panel) {
        return;
    }

    const defaultState = { scale: 100, hc: false, dyslexia: false, links: false, motion: false };
    let state = { ...defaultState };
    let hasSavedState = false;

    try {
        const saved = localStorage.getItem(STORAGE_KEY);
        if (saved) {
            state = { ...defaultState, ...JSON.parse(saved) };
            hasSavedState = true;
        }
    } catch {
        state = { ...defaultState };
    }

    const applyState = (persist = true) => {
        const clampedScale = Math.min(200, Math.max(100, Number(state.scale) || 100));
        state.scale = clampedScale;
        if (clampedScale === 100) {
            document.documentElement.style.removeProperty('font-size');
        } else {
            document.documentElement.style.fontSize = `${clampedScale}%`;
        }
        document.documentElement.classList.toggle('a11y-hc', Boolean(state.hc));
        document.documentElement.classList.toggle('a11y-dyslexia', Boolean(state.dyslexia));
        document.documentElement.classList.toggle('a11y-highlight-links', Boolean(state.links));
        document.documentElement.classList.toggle('a11y-no-motion', Boolean(state.motion));

        if (scaleLabel) {
            scaleLabel.textContent = `${clampedScale}%`;
        }

        ['hc', 'dyslexia', 'links', 'motion'].forEach((key) => {
            const btn = panel.querySelector(`[data-a11y-toggle="${key}"]`);
            const badge = panel.querySelector(`[data-a11y-state="${key}"]`);
            const active = Boolean(state[key]);
            if (btn) {
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            }
            if (badge) {
                badge.textContent = active ? 'Aktif' : 'Nonaktif';
                badge.classList.toggle('text-primary', active);
                badge.classList.toggle('font-bold', active);
            }
        });

        if (persist) {
            try {
                localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
            } catch {
                // Ignore storage quota issues
            }
        }

        window.dispatchEvent(new CustomEvent('satker:motion-change', {
            detail: { reduced: isReducedMotionActive() },
        }));
    };

    const openPanel = () => {
        panel.hidden = false;
        toggleBtn.setAttribute('aria-expanded', 'true');
        closeBtn?.focus();
    };

    const closePanel = (returnFocus = false) => {
        panel.hidden = true;
        toggleBtn.setAttribute('aria-expanded', 'false');
        if (returnFocus) {
            toggleBtn.focus();
        }
    };

    toggleBtn.addEventListener('click', () => {
        if (panel.hidden) {
            openPanel();
        } else {
            closePanel(false);
        }
    });

    document.querySelectorAll('[data-open-a11y]').forEach((trigger) => {
        trigger.addEventListener('click', () => openPanel());
    });

    closeBtn?.addEventListener('click', () => closePanel(true));

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.hidden) {
            closePanel(true);
        }
    });

    document.getElementById('a11y-scale-up')?.addEventListener('click', () => {
        state.scale = Math.min(200, state.scale + 25);
        applyState();
    });

    document.getElementById('a11y-scale-down')?.addEventListener('click', () => {
        state.scale = Math.max(100, state.scale - 25);
        applyState();
    });

    panel.querySelectorAll('[data-a11y-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const key = btn.getAttribute('data-a11y-toggle');
            if (key && Object.prototype.hasOwnProperty.call(state, key)) {
                state[key] = !state[key];
                applyState();
            }
        });
    });

    document.getElementById('a11y-reset-btn')?.addEventListener('click', () => {
        state = { ...defaultState };
        if ('speechSynthesis' in window) {
            window.speechSynthesis.cancel();
        }
        applyState();
        if (ttsStatus) {
            ttsStatus.textContent = 'Pengaturan aksesibilitas dikembalikan ke awal.';
        }
    });

    const speakText = (text) => {
        if (!('speechSynthesis' in window)) {
            if (ttsStatus) {
                ttsStatus.textContent = 'Peramban tidak mendukung fitur pembaca suara Web Speech API.';
            }
            return;
        }
        const cleanText = (text || '').replace(/\s+/g, ' ').trim();
        if (!cleanText) {
            if (ttsStatus) {
                ttsStatus.textContent = 'Tidak ada teks yang dipilih untuk dibacakan.';
            }
            return;
        }
        window.speechSynthesis.cancel();
        const utterance = new SpeechSynthesisUtterance(cleanText.slice(0, 6000));
        utterance.lang = 'id-ID';
        utterance.rate = 0.95;
        utterance.onstart = () => {
            if (ttsStatus) {
                ttsStatus.textContent = 'Sedang membacakan teks (id-ID)...';
            }
        };
        utterance.onend = () => {
            if (ttsStatus) {
                ttsStatus.textContent = 'Pembacaan selesai.';
            }
        };
        window.speechSynthesis.speak(utterance);
    };

    document.getElementById('a11y-tts-read-page')?.addEventListener('click', () => {
        const mainEl = document.getElementById('konten-utama');
        speakText(mainEl ? mainEl.innerText : document.body.innerText);
    });

    document.getElementById('a11y-tts-read-selection')?.addEventListener('click', () => {
        const selected = window.getSelection ? window.getSelection().toString() : '';
        speakText(selected);
    });

    document.getElementById('a11y-tts-stop')?.addEventListener('click', () => {
        if ('speechSynthesis' in window) {
            window.speechSynthesis.cancel();
        }
        if (ttsStatus) {
            ttsStatus.textContent = 'Pembacaan suara dihentikan.';
        }
    });

    if (hasSavedState) {
        applyState(false);
    }
};

const initHeroSlider = () => {
    const container = document.querySelector('[data-hero-slider]');
    if (!container) {
        return;
    }

    const slides = Array.from(container.querySelectorAll('[data-hero-slide]'));
    const mediaSlides = Array.from(container.querySelectorAll('[data-hero-media-slide]'));
    if (slides.length <= 1) {
        return;
    }

    const dots = Array.from(container.querySelectorAll('[data-slider-dot]'));
    const tabs = Array.from(container.querySelectorAll('[data-slider-tab]'));
    const prevBtns = Array.from(container.querySelectorAll('[data-slider-prev]'));
    const nextBtns = Array.from(container.querySelectorAll('[data-slider-next]'));
    const pauseBtns = Array.from(container.querySelectorAll('[data-slider-pause]'));
    const counterEls = Array.from(container.querySelectorAll('[data-slider-counter]'));
    const captionEl = container.querySelector('[data-slider-caption]');
    const progressEl = container.querySelector('[data-slider-progress]');

    let index = 0;
    let autoTimer = null;
    let paused = false;
    let touchStartX = null;

    const hydrateSlideImage = (slideEl) => {
        const img = slideEl?.querySelector('img[data-lazy-src]');
        if (!img) {
            return;
        }
        const lazySrc = img.getAttribute('data-lazy-src');
        const lazySrcset = img.getAttribute('data-lazy-srcset');
        const lazySizes = img.getAttribute('data-lazy-sizes');
        if (lazySrcset) {
            img.setAttribute('srcset', lazySrcset);
            img.removeAttribute('data-lazy-srcset');
        }
        if (lazySizes) {
            img.setAttribute('sizes', lazySizes);
            img.removeAttribute('data-lazy-sizes');
        }
        if (lazySrc) {
            img.setAttribute('src', lazySrc);
            img.removeAttribute('data-lazy-src');
        }
    };

    const restartBar = (bar) => {
        if (!bar) {
            return;
        }
        bar.classList.remove('pub-slider-progress-bar', 'is-paused');
        if (!paused && !isReducedMotionActive()) {
            window.requestAnimationFrame(() => {
                window.requestAnimationFrame(() => {
                    if (!paused && !isReducedMotionActive()) {
                        bar.classList.add('pub-slider-progress-bar');
                    }
                });
            });
        }
    };

    const restartProgressBar = () => {
        restartBar(progressEl);
        tabs.forEach((tab, i) => {
            const tabBar = tab.querySelector('[data-slider-tab-progress]');
            if (!tabBar) {
                return;
            }
            const active = i === index;
            tabBar.classList.toggle('opacity-0', !active);
            if (active) {
                restartBar(tabBar);
            } else {
                tabBar.classList.remove('pub-slider-progress-bar', 'is-paused');
            }
        });
    };

    const showSlide = (nextIdx, animate = true) => {
        index = (nextIdx + slides.length) % slides.length;
        hydrateSlideImage(slides[index]);
        hydrateSlideImage(mediaSlides[index]);

        slides.forEach((el, i) => {
            const active = i === index;
            el.hidden = !active;
            el.classList.remove('pub-slide-enter');
            if (active && animate) {
                window.requestAnimationFrame(() => {
                    el.classList.add('pub-slide-enter');
                });
            }
        });

        mediaSlides.forEach((el, i) => {
            const active = i === index;
            el.hidden = !active;
            el.classList.remove('pub-media-enter');
            if (active && animate) {
                window.requestAnimationFrame(() => {
                    el.classList.add('pub-media-enter');
                });
            }
        });

        if (counterEls.length > 0) {
            const cur = String(index + 1).padStart(2, '0');
            const tot = String(slides.length).padStart(2, '0');
            counterEls.forEach((el) => {
                el.textContent = `${cur} / ${tot}`;
            });
        }

        if (captionEl) {
            captionEl.textContent = slides[index]?.getAttribute('data-slide-title') || '';
        }

        dots.forEach((dot, i) => {
            const active = i === index;
            const pill = dot.querySelector('[data-slider-pill]');
            if (pill) {
                pill.classList.toggle('w-6', active);
                pill.classList.toggle('bg-gold', active);
                pill.classList.toggle('w-2.5', !active);
                pill.classList.toggle('bg-white/30', !active);
            } else {
                dot.classList.toggle('bg-gold', active);
                dot.classList.toggle('text-ink', active);
            }
            dot.setAttribute('aria-current', active ? 'true' : 'false');
        });

        tabs.forEach((tab, i) => {
            const active = i === index;
            tab.setAttribute('aria-current', active ? 'true' : 'false');
            tab.classList.toggle('bg-white/10', active);
            tab.classList.toggle('text-white', active);
            tab.classList.toggle('text-emerald-100/75', !active);
            const num = tab.querySelector('[data-slider-tab-num]');
            if (num) {
                num.classList.toggle('text-amber-300', active);
                num.classList.toggle('text-emerald-200/70', !active);
            }
        });

        restartProgressBar();

        window.dispatchEvent(new CustomEvent('satker:slide-change', {
            detail: { index, slideEl: slides[index] },
        }));
    };

    const stopAuto = () => {
        if (autoTimer) {
            window.clearInterval(autoTimer);
            autoTimer = null;
        }
        progressEl?.classList.add('is-paused');
        container.querySelectorAll('[data-slider-tab-progress]').forEach((b) => b.classList.add('is-paused'));
    };

    const startAuto = () => {
        stopAuto();
        if (!paused && !isReducedMotionActive() && slides.length > 1 && !document.hidden) {
            progressEl?.classList.remove('is-paused');
            tabs[index]?.querySelector('[data-slider-tab-progress]')?.classList.remove('is-paused');
            autoTimer = window.setInterval(() => showSlide(index + 1), 7000);
        }
    };

    const setPaused = (value) => {
        paused = value;
        pauseBtns.forEach((btn) => {
            btn.setAttribute('aria-pressed', paused ? 'true' : 'false');
            const label = btn.querySelector('[data-slider-pause-label]');
            if (label) {
                label.textContent = paused ? 'Putar' : 'Jeda';
            } else {
                btn.textContent = paused ? 'Putar' : 'Jeda';
            }
        });
        if (paused) {
            stopAuto();
        } else {
            restartProgressBar();
            startAuto();
        }
    };

    prevBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            showSlide(index - 1);
            startAuto();
        });
    });

    nextBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            showSlide(index + 1);
            startAuto();
        });
    });

    dots.forEach((dot) => {
        dot.addEventListener('click', () => {
            showSlide(Number(dot.getAttribute('data-slider-dot')));
            startAuto();
        });
    });

    tabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            showSlide(Number(tab.getAttribute('data-slider-tab')));
            startAuto();
        });
    });

    pauseBtns.forEach((btn) => {
        btn.addEventListener('click', () => setPaused(!paused));
    });

    container.addEventListener('keydown', (event) => {
        const tag = (event.target?.tagName || '').toLowerCase();
        if (tag === 'input' || tag === 'textarea') {
            return;
        }
        if (event.key === 'ArrowLeft') {
            event.preventDefault();
            showSlide(index - 1);
            startAuto();
        } else if (event.key === 'ArrowRight') {
            event.preventDefault();
            showSlide(index + 1);
            startAuto();
        }
    });

    container.addEventListener('touchstart', (event) => {
        if (event.touches.length === 1) {
            touchStartX = event.touches[0].clientX;
        }
    }, { passive: true });

    container.addEventListener('touchend', (event) => {
        if (touchStartX === null || event.changedTouches.length !== 1) {
            return;
        }
        const deltaX = event.changedTouches[0].clientX - touchStartX;
        touchStartX = null;
        if (Math.abs(deltaX) >= 45) {
            showSlide(deltaX < 0 ? index + 1 : index - 1);
            startAuto();
        }
    }, { passive: true });

    container.addEventListener('mouseenter', () => {
        if (!paused) {
            stopAuto();
        }
    });
    container.addEventListener('mouseleave', startAuto);
    container.addEventListener('focusin', () => {
        if (!paused) {
            stopAuto();
        }
    });
    container.addEventListener('focusout', (event) => {
        if (!container.contains(event.relatedTarget)) {
            startAuto();
        }
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stopAuto();
        } else {
            startAuto();
        }
    });
    window.addEventListener('satker:motion-change', (event) => {
        if (event.detail?.reduced) {
            setPaused(true);
        }
    });

    // Slide 0 is already server-rendered active with progress animation; avoid redundant boot DOM mutations and forced reflows.
    if (isReducedMotionActive()) {
        setPaused(true);
    } else {
        startAuto();
    }
};

const initReadProgress = () => {
    const bar = document.querySelector('[data-read-progress]');
    if (!bar) {
        return;
    }

    let ticking = false;
    const update = () => {
        ticking = false;
        const doc = document.documentElement;
        const max = Math.max(1, doc.scrollHeight - window.innerHeight);
        const ratio = Math.min(1, Math.max(0, window.scrollY / max));
        bar.style.setProperty('--read-progress', ratio.toFixed(4));
    };

    const onScroll = () => {
        if (!ticking) {
            ticking = true;
            window.requestAnimationFrame(update);
        }
    };

    window.addEventListener('scroll', onScroll, { passive: true });
    update();
};

const initSimtepaTabs = () => {
    document.querySelectorAll('[data-simtepa-embed-block]').forEach((container) => {
        if (container.dataset.simtepaBound) {
            return;
        }
        container.dataset.simtepaBound = '1';

        const mode = container.getAttribute('data-embed-mode') || 'iframe';
        const stage = container.querySelector('[data-embed-stage]');
        const frameWrap = container.querySelector('[data-embed-frame-wrap]');
        const iframe = container.querySelector('[data-simtepa-iframe]');
        const htmlLink = container.querySelector('[data-simtepa-html-link]');
        const jsonLink = container.querySelector('[data-simtepa-json-link]');
        const reloadBtn = container.querySelector('[data-simtepa-reload-btn]');
        const fullscreenBtn = container.querySelector('[data-embed-fullscreen-btn]');
        const fullscreenLabel = container.querySelector('[data-embed-fullscreen-label]');
        const heightBtns = Array.from(container.querySelectorAll('[data-embed-height-btn]'));
        const buttons = Array.from(container.querySelectorAll('[data-simtepa-tab-btn]'));
        const searchInput = container.querySelector('[data-simtepa-search]');
        const cards = Array.from(container.querySelectorAll('[data-simtepa-card]'));
        const emptyNotice = container.querySelector('[data-simtepa-empty]');

        if (searchInput && cards.length > 0) {
            searchInput.addEventListener('input', () => {
                const q = searchInput.value.trim().toLowerCase();
                let visible = 0;
                cards.forEach((card) => {
                    const text = card.getAttribute('data-search-text') || '';
                    const match = q === '' || text.includes(q);
                    card.hidden = !match;
                    if (match) {
                        visible += 1;
                    }
                });
                if (emptyNotice) {
                    emptyNotice.hidden = visible > 0;
                }
            });
        }

        if (reloadBtn && iframe) {
            reloadBtn.addEventListener('click', () => {
                const currentSrc = iframe.getAttribute('src');
                if (!currentSrc) {
                    return;
                }
                iframe.setAttribute('src', 'about:blank');
                window.setTimeout(() => {
                    iframe.setAttribute('src', currentSrc);
                }, 40);
            });
        }

        // Height preset controls (Adaptif / Lega / Ekstra)
        const applyHeightPreset = (preset) => {
            if (!iframe) {
                return;
            }
            if (preset === 'tall') {
                iframe.style.height = '980px';
            } else if (preset === 'full') {
                iframe.style.height = '1440px';
            } else {
                iframe.style.height = '';
            }
            heightBtns.forEach((btn) => {
                const active = btn.getAttribute('data-embed-height-btn') === preset;
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                btn.classList.toggle('bg-white', active);
                btn.classList.toggle('font-semibold', active);
                btn.classList.toggle('text-primary', active);
                btn.classList.toggle('shadow-2xs', active);
                btn.classList.toggle('font-medium', !active);
                btn.classList.toggle('text-ink-muted', !active);
            });
        };

        heightBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                applyHeightPreset(btn.getAttribute('data-embed-height-btn') || 'auto');
            });
        });

        // Fullscreen focus mode overlay (works reliably across desktop, tablet & mobile)
        let isFullscreen = false;
        let savedInlineHeight = '';

        const setFullscreen = (enable) => {
            if (!stage || !iframe) {
                return;
            }
            isFullscreen = enable;
            stage.classList.toggle('fixed', enable);
            stage.classList.toggle('inset-0', enable);
            stage.classList.toggle('z-[90]', enable);
            stage.classList.toggle('flex', enable);
            stage.classList.toggle('flex-col', enable);
            stage.classList.toggle('bg-mist', enable);
            stage.classList.toggle('p-3', enable);
            stage.classList.toggle('sm:p-5', enable);
            if (frameWrap) {
                frameWrap.classList.toggle('flex-1', enable);
            }
            if (enable) {
                savedInlineHeight = iframe.style.height;
                iframe.style.height = '100%';
                document.body.style.overflow = 'hidden';
            } else {
                iframe.style.height = savedInlineHeight;
                document.body.style.overflow = '';
            }
            if (fullscreenBtn) {
                fullscreenBtn.setAttribute('aria-pressed', enable ? 'true' : 'false');
            }
            if (fullscreenLabel) {
                fullscreenLabel.textContent = enable ? 'Tutup Layar Penuh (Esc)' : 'Layar Penuh';
            }
        };

        if (fullscreenBtn) {
            fullscreenBtn.addEventListener('click', () => setFullscreen(!isFullscreen));
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && isFullscreen) {
                    setFullscreen(false);
                    fullscreenBtn.focus();
                }
            });
        }

        // Same-origin & postMessage dynamic auto-height when supported by embedded app
        if (iframe) {
            const trySameOriginResize = () => {
                if (isFullscreen) {
                    return;
                }
                try {
                    const doc = iframe.contentWindow?.document;
                    if (!doc || !doc.body) {
                        return;
                    }
                    const measured = Math.max(doc.body.scrollHeight, doc.documentElement?.scrollHeight || 0);
                    if (measured >= 320 && measured <= 5000) {
                        iframe.style.height = `${measured + 24}px`;
                    }
                } catch (_err) {
                    // Cross-origin iframe blocked by browser SOP; viewport-adaptive height remains active.
                }
            };

            iframe.addEventListener('load', trySameOriginResize);
            window.addEventListener('message', (event) => {
                if (isFullscreen || event.source !== iframe.contentWindow) {
                    return;
                }
                const payload = event.data;
                const reported = typeof payload === 'number'
                    ? payload
                    : (payload && typeof payload === 'object' ? Number(payload.height || payload.frameHeight || 0) : 0);
                if (Number.isFinite(reported) && reported >= 320 && reported <= 5000) {
                    iframe.style.height = `${Math.round(reported) + 24}px`;
                }
            });
        }

        if (mode === 'iframe') {
            buttons.forEach((btn) => {
                btn.addEventListener('click', (e) => {
                    const htmlUrl = btn.getAttribute('data-html-url');
                    const jsonUrl = btn.getAttribute('data-json-url');
                    if (!iframe || !htmlUrl) {
                        return;
                    }
                    e.preventDefault();
                    iframe.src = htmlUrl;
                    if (htmlLink) {
                        htmlLink.href = htmlUrl;
                    }
                    if (jsonLink && jsonUrl) {
                        jsonLink.href = jsonUrl;
                    }
                    buttons.forEach((b) => {
                        const active = b === btn;
                        b.setAttribute('aria-selected', active ? 'true' : 'false');
                        b.classList.toggle('bg-primary', active);
                        b.classList.toggle('text-white', active);
                        b.classList.toggle('shadow-2xs', active);
                        b.classList.toggle('border', !active);
                        b.classList.toggle('border-hairline', !active);
                        b.classList.toggle('bg-white', !active);
                        b.classList.toggle('text-ink', !active);
                    });
                });
            });
        }
    });
};

const initPostCommentCaptcha = () => {
    const img = document.getElementById('comment-captcha-img');
    const text = document.getElementById('comment-captcha-text');
    const refresh = document.getElementById('comment-captcha-refresh');
    const mode = document.getElementById('comment-captcha-mode');

    if (!img || !refresh || !mode) {
        return;
    }

    const imgEndpoint = img.dataset.captchaImgUrl || '/captcha-image';
    const textEndpoint = img.dataset.captchaTextUrl || '/captcha-text';
    let textMode = false;

    const loadImage = () => {
        img.hidden = false;
        if (text) {
            text.hidden = true;
        }
        img.src = `${imgEndpoint}?t=${Date.now()}`;
    };

    const loadText = async () => {
        if (!text) {
            loadImage();
            return;
        }
        try {
            const response = await fetch(textEndpoint, { cache: 'no-store' });
            text.textContent = (await response.text()).trim();
            text.hidden = false;
            img.hidden = true;
        } catch {
            textMode = false;
            mode.setAttribute('aria-expanded', 'false');
            mode.textContent = 'Mode teks';
            loadImage();
        }
    };

    refresh.addEventListener('click', () => (textMode ? loadText() : loadImage()));

    mode.addEventListener('click', () => {
        textMode = !textMode;
        mode.setAttribute('aria-expanded', textMode ? 'true' : 'false');
        mode.textContent = textMode ? 'Mode gambar' : 'Mode teks';
        if (textMode) {
            loadText();
        } else {
            loadImage();
        }
    });
};

const initShareCopy = () => {
    document.querySelectorAll('[data-copy-share-url]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const url = btn.getAttribute('data-copy-share-url') || window.location.href;
            const status = btn.parentElement?.querySelector('[data-share-status]');
            try {
                await navigator.clipboard.writeText(url);
                if (status) {
                    status.textContent = 'Tautan disalin';
                    window.setTimeout(() => {
                        status.textContent = '';
                    }, 2500);
                }
            } catch {
                if (status) {
                    status.textContent = url;
                }
            }
        });
    });
};

const initImageErrorFallback = () => {
    document.querySelectorAll('img[data-hide-on-error]').forEach((img) => {
        if (img.complete && img.naturalWidth === 0) {
            img.remove();
            return;
        }
        img.addEventListener(
            'error',
            () => {
                img.remove();
            },
            { once: true },
        );
    });
};

const initHomeTodayTabs = () => {
    document.querySelectorAll('[data-home-tabs]').forEach((container) => {
        const tabs = Array.from(container.querySelectorAll('[data-home-tab]'));
        const panels = Array.from(container.querySelectorAll('[data-home-tabpanel]'));
        if (tabs.length === 0 || panels.length === 0) {
            return;
        }

        const activate = (targetKey, focusTab = false) => {
            tabs.forEach((tab) => {
                const isActive = tab.getAttribute('data-home-tab') === targetKey;
                tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
                tab.setAttribute('tabindex', isActive ? '0' : '-1');
                tab.classList.toggle('bg-primary', isActive);
                tab.classList.toggle('text-white', isActive);
                tab.classList.toggle('font-bold', isActive);
                tab.classList.toggle('bg-ivory', !isActive);
                tab.classList.toggle('text-ink-body', !isActive);
                tab.classList.toggle('font-semibold', !isActive);
                const badge = tab.querySelector('span:last-child');
                if (badge) {
                    badge.classList.toggle('bg-white/20', isActive);
                    badge.classList.toggle('text-white', isActive);
                    badge.classList.toggle('bg-hairline', !isActive);
                    badge.classList.toggle('text-primary-deep', !isActive);
                }
                if (isActive && focusTab) {
                    tab.focus();
                }
            });

            panels.forEach((panel) => {
                const isMatch = panel.getAttribute('data-home-tabpanel') === targetKey;
                panel.hidden = !isMatch;
            });

            window.dispatchEvent(new CustomEvent('satker:home-tab-change', {
                detail: { key: targetKey },
            }));
        };

        tabs.forEach((tab, idx) => {
            tab.addEventListener('click', () => {
                activate(tab.getAttribute('data-home-tab') || '');
            });

            tab.addEventListener('keydown', (event) => {
                let nextIdx = null;
                if (event.key === 'ArrowRight') {
                    nextIdx = (idx + 1) % tabs.length;
                } else if (event.key === 'ArrowLeft') {
                    nextIdx = (idx - 1 + tabs.length) % tabs.length;
                } else if (event.key === 'Home') {
                    nextIdx = 0;
                } else if (event.key === 'End') {
                    nextIdx = tabs.length - 1;
                }
                if (nextIdx !== null) {
                    event.preventDefault();
                    activate(tabs[nextIdx].getAttribute('data-home-tab') || '', true);
                }
            });
        });
    });
};

const initFloatingCctvWidget = () => {
    const root = document.querySelector('[data-cctv-widget]');
    if (!root) {
        return;
    }

    const STORAGE_KEY = 'satkercms_cctv_v1';
    const cctvUrl = root.getAttribute('data-cctv-url') || '';
    const embedUrl = root.getAttribute('data-cctv-embed-url') || '';
    const canInlineEmbed = root.getAttribute('data-cctv-embeddable') === '1' && embedUrl !== '';
    const toggleBtn = root.querySelector('[data-cctv-toggle]');
    const panel = root.querySelector('[data-cctv-panel]');
    const dragHandle = root.querySelector('[data-cctv-drag-handle]');
    const minimizeBtn = root.querySelector('[data-cctv-minimize]');
    const closeBtn = root.querySelector('[data-cctv-close]');
    const stage = root.querySelector('[data-cctv-stage]');
    const loadingEl = root.querySelector('[data-cctv-loading]');
    const iframe = root.querySelector('[data-cctv-iframe]');
    const fallbackEl = root.querySelector('[data-cctv-fallback]');
    const fallbackText = root.querySelector('[data-cctv-fallback-text]');
    const fallbackToggleBtn = root.querySelector('[data-cctv-toggle-fallback]');
    const popupBtn = root.querySelector('[data-cctv-popup]');
    const retryBtn = root.querySelector('[data-cctv-retry]');
    const statusDot = root.querySelector('[data-cctv-status-dot]');

    if (!toggleBtn || !panel || !cctvUrl) {
        return;
    }

    let offset = { x: 0, y: 0 };
    let isLoaded = false;
    let isFallback = !canInlineEmbed;
    let popupRef = null;

    const launchFloatingPopup = () => {
        const w = 520;
        const h = 380;
        const screenLeft = typeof window.screenLeft === 'number' ? window.screenLeft : window.screenX || 0;
        const screenTop = typeof window.screenTop === 'number' ? window.screenTop : window.screenY || 0;
        const availW = window.screen?.availWidth || window.innerWidth || 1280;
        const availH = window.screen?.availHeight || window.innerHeight || 720;
        const left = Math.max(screenLeft + 16, screenLeft + availW - w - 24);
        const top = Math.max(screenTop + 16, screenTop + availH - h - 48);
        const features = `popup=yes,width=${w},height=${h},left=${Math.round(left)},top=${Math.round(top)},resizable=yes,scrollbars=yes`;

        try {
            popupRef = window.open(cctvUrl, 'satkercms_cctv_aco_popup', features);
            if (popupRef && !popupRef.closed) {
                popupRef.focus();
                return true;
            }
        } catch {
            // Popup blocked by browser policy
        }

        return false;
    };

    try {
        const saved = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');
        if (saved && typeof saved === 'object') {
            if (Number.isFinite(saved.x) && Number.isFinite(saved.y)) {
                offset = { x: saved.x, y: saved.y };
            }
        }
    } catch {
        // Ignore storage errors
    }

    const savePrefs = (extra = {}) => {
        try {
            const current = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');
            localStorage.setItem(STORAGE_KEY, JSON.stringify({
                ...(current && typeof current === 'object' ? current : {}),
                x: Math.round(offset.x),
                y: Math.round(offset.y),
                ...extra,
            }));
        } catch {
            // Ignore storage quota issues
        }
    };

    const clampOffset = (x, y) => {
        const rect = panel.getBoundingClientRect();
        const width = rect.width || 344;
        const height = rect.height || 260;
        const maxLeft = -(window.innerWidth - width - 32);
        const maxUp = -(window.innerHeight - height - 32);

        return {
            x: Math.min(12, Math.max(Math.min(0, maxLeft), x)),
            y: Math.min(12, Math.max(Math.min(0, maxUp), y)),
        };
    };

    const applyTransform = () => {
        offset = clampOffset(offset.x, offset.y);
        panel.style.transform = `translate3d(${offset.x}px, ${offset.y}px, 0)`;
    };

    const showFallback = (enable) => {
        isFallback = enable;
        if (stage) {
            stage.hidden = enable;
        }
        if (fallbackEl) {
            fallbackEl.hidden = !enable;
        }
        if (fallbackToggleBtn) {
            fallbackToggleBtn.textContent = enable ? 'Coba tampilkan embed' : 'Siaran tidak tampil?';
        }
        if (statusDot) {
            statusDot.classList.toggle('bg-amber-400', enable);
            statusDot.classList.toggle('bg-emerald-400', !enable);
        }
    };

    const ensureEmbedLoaded = (forceReload = false) => {
        if (!canInlineEmbed || !iframe || (!forceReload && isLoaded)) {
            return;
        }
        showFallback(false);
        if (loadingEl) {
            loadingEl.hidden = false;
        }
        iframe.src = embedUrl;
        isLoaded = true;
    };

    const showCardPanel = () => {
        toggleBtn.hidden = true;
        panel.hidden = false;
        toggleBtn.setAttribute('aria-expanded', 'true');
        applyTransform();
        if (canInlineEmbed) {
            ensureEmbedLoaded(false);
        }
        savePrefs({ dismissed: false });
        minimizeBtn?.focus();
    };

    const openPanel = () => {
        if (!canInlineEmbed && window.innerWidth >= 768) {
            const opened = launchFloatingPopup();
            if (opened) {
                savePrefs({ dismissed: false });
                return;
            }
            if (fallbackText) {
                fallbackText.textContent = 'Browser memblokir jendela mini otomatis. Izinkan popup atau buka siaran langsung melalui tombol Portal ACO di bawah.';
            }
        }
        showCardPanel();
    };

    const minimizePanel = (restoreFocus = true) => {
        panel.hidden = true;
        toggleBtn.hidden = false;
        toggleBtn.setAttribute('aria-expanded', 'false');
        savePrefs({ dismissed: false });
        if (restoreFocus) {
            toggleBtn.focus();
        }
    };

    const closeWidget = () => {
        panel.hidden = true;
        toggleBtn.hidden = false;
        toggleBtn.setAttribute('aria-expanded', 'false');
        if (iframe && isLoaded) {
            iframe.removeAttribute('src');
            isLoaded = false;
        }
        savePrefs({ dismissed: false });
        toggleBtn.focus();
    };

    toggleBtn.addEventListener('click', openPanel);
    minimizeBtn?.addEventListener('click', () => minimizePanel(true));
    closeBtn?.addEventListener('click', closeWidget);
    popupBtn?.addEventListener('click', () => {
        const opened = launchFloatingPopup();
        if (opened) {
            minimizePanel(false);
        }
    });

    document.querySelectorAll('[data-open-cctv]').forEach((trigger) => {
        trigger.addEventListener('click', openPanel);
    });

    fallbackToggleBtn?.addEventListener('click', () => {
        if (isFallback) {
            ensureEmbedLoaded(true);
        } else {
            showFallback(true);
        }
    });

    retryBtn?.addEventListener('click', () => ensureEmbedLoaded(true));

    iframe?.addEventListener('load', () => {
        if (loadingEl) {
            loadingEl.hidden = true;
        }
    });

    iframe?.addEventListener('error', () => {
        if (loadingEl) {
            loadingEl.hidden = true;
        }
        showFallback(true);
    });

    // Pointer Dragging on Header Handle
    if (dragHandle) {
        let dragging = false;
        let startX = 0;
        let startY = 0;
        let originX = 0;
        let originY = 0;

        dragHandle.addEventListener('pointerdown', (event) => {
            if (event.target.closest?.('button, a')) {
                return;
            }
            dragging = true;
            startX = event.clientX;
            startY = event.clientY;
            originX = offset.x;
            originY = offset.y;
            dragHandle.setPointerCapture?.(event.pointerId);
        });

        dragHandle.addEventListener('pointermove', (event) => {
            if (!dragging) {
                return;
            }
            offset = clampOffset(originX + (event.clientX - startX), originY + (event.clientY - startY));
            panel.style.transform = `translate3d(${offset.x}px, ${offset.y}px, 0)`;
        });

        const stopDrag = () => {
            if (!dragging) {
                return;
            }
            dragging = false;
            savePrefs();
        };

        dragHandle.addEventListener('pointerup', stopDrag);
        dragHandle.addEventListener('pointercancel', stopDrag);

        // Keyboard movement for accessibility
        dragHandle.addEventListener('keydown', (event) => {
            const step = event.shiftKey ? 48 : 24;
            let moved = true;
            if (event.key === 'ArrowLeft') {
                offset.x -= step;
            } else if (event.key === 'ArrowRight') {
                offset.x += step;
            } else if (event.key === 'ArrowUp') {
                offset.y -= step;
            } else if (event.key === 'ArrowDown') {
                offset.y += step;
            } else {
                moved = false;
            }
            if (moved) {
                event.preventDefault();
                applyTransform();
                savePrefs();
            }
        });
    }

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.hidden) {
            minimizePanel(true);
        }
    });

    window.addEventListener('resize', () => {
        if (!panel.hidden) {
            applyTransform();
        }
    }, { passive: true });
};

const initNativeDataViews = () => {
    document.querySelectorAll('[data-native-filter-scope]').forEach((scope) => {
        if (scope.dataset.filterBound) {
            return;
        }
        scope.dataset.filterBound = '1';

        const input = scope.querySelector('[data-native-filter]');
        const items = Array.from(scope.querySelectorAll('[data-filter-item]'));
        const emptyEl = scope.querySelector('[data-filter-empty]');

        if (!input || items.length === 0) {
            return;
        }

        input.addEventListener('input', () => {
            const q = input.value.trim().toLowerCase();
            let matchedDesktop = 0;
            let matchedAny = 0;

            items.forEach((item) => {
                const text = item.getAttribute('data-search-text') || '';
                const match = q === '' || text.includes(q);
                item.hidden = !match;
                if (match) {
                    matchedAny += 1;
                    if (item.getAttribute('data-filter-item') === 'desktop') {
                        matchedDesktop += 1;
                    }
                }
            });

            if (emptyEl) {
                emptyEl.hidden = matchedAny > 0 || matchedDesktop > 0;
            }
        });
    });

    document.querySelectorAll('[data-org-chart-stage]').forEach((stage) => {
        if (stage.dataset.orgBound) {
            return;
        }
        stage.dataset.orgBound = '1';

        const btn = stage.querySelector('[data-org-fullscreen-btn]');
        const label = stage.querySelector('[data-org-fullscreen-label]');
        const canvas = stage.querySelector('[data-org-chart-canvas]');

        if (!btn) {
            return;
        }

        let isFull = false;

        const toggle = (enable) => {
            isFull = enable;
            stage.classList.toggle('fixed', enable);
            stage.classList.toggle('inset-0', enable);
            stage.classList.toggle('z-[90]', enable);
            stage.classList.toggle('flex', enable);
            stage.classList.toggle('flex-col', enable);
            stage.classList.toggle('bg-mist', enable);
            stage.classList.toggle('p-3', enable);
            stage.classList.toggle('sm:p-5', enable);
            if (canvas) {
                canvas.classList.toggle('flex-1', enable);
            }
            document.body.style.overflow = enable ? 'hidden' : '';
            btn.setAttribute('aria-pressed', enable ? 'true' : 'false');
            if (label) {
                label.textContent = enable ? 'Tutup Layar Penuh (Esc)' : 'Layar Penuh';
            }
        };

        btn.addEventListener('click', () => toggle(!isFull));
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && isFull) {
                toggle(false);
                btn.focus();
            }
        });
    });
};

const initLiveClock = () => {
    const roots = Array.from(document.querySelectorAll('[data-live-clock]'));
    if (roots.length === 0) {
        return;
    }

    const desktopMedia = window.matchMedia ? window.matchMedia('(min-width: 1024px)') : null;
    const formatters = new Map();

    const getFormatters = (tz) => {
        if (formatters.has(tz)) {
            return formatters.get(tz);
        }
        try {
            const pair = {
                date: new Intl.DateTimeFormat('id-ID', {
                    timeZone: tz,
                    weekday: 'long',
                    day: '2-digit',
                    month: 'short',
                    year: 'numeric',
                }),
                time: new Intl.DateTimeFormat('id-ID', {
                    timeZone: tz,
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                    hour12: false,
                }),
            };
            formatters.set(tz, pair);
            return pair;
        } catch {
            formatters.set(tz, null);
            return null;
        }
    };

    const items = roots
        .map((root) => ({
            textEl: root.querySelector('[data-live-clock-text]'),
            tz: root.getAttribute('data-clock-tz') || 'Asia/Makassar',
            tzLabel: root.getAttribute('data-clock-tz-label') || 'WITA',
        }))
        .filter((item) => item.textEl !== null);

    if (items.length === 0) {
        return;
    }

    const renderAll = () => {
        const now = new Date();
        const iso = now.toISOString();
        items.forEach(({ textEl, tz, tzLabel }) => {
            const pair = getFormatters(tz);
            if (!pair) {
                return;
            }
            const datePart = pair.date.format(now);
            const timePart = pair.time.format(now).replace(/\./g, ':');
            textEl.textContent = `${datePart} \u00B7 ${timePart} ${tzLabel}`;
            textEl.setAttribute('datetime', iso);
        });
    };

    let timer = null;
    const stop = () => {
        if (timer !== null) {
            window.clearInterval(timer);
            timer = null;
        }
    };

    const start = () => {
        if (timer !== null || document.hidden || (desktopMedia && !desktopMedia.matches)) {
            return;
        }
        timer = window.setInterval(renderAll, 1000);
    };

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stop();
        } else {
            renderAll();
            start();
        }
    });

    desktopMedia?.addEventListener?.('change', () => {
        if (desktopMedia.matches) {
            renderAll();
            start();
        } else {
            stop();
        }
    });

    start();
};

const initScheduleTicker = () => {
    document.querySelectorAll('[data-schedule-ticker]').forEach((scroller) => {
        if (scroller.dataset.tickerBound) {
            return;
        }
        scroller.dataset.tickerBound = '1';

        const panel = scroller.closest('[data-home-tabpanel]') || scroller.parentElement;
        const toggleBtn = panel?.querySelector('[data-schedule-ticker-toggle]');

        let userPaused = isReducedMotionActive();
        let interacting = false;
        let inViewport = false;
        let resumeTimer = null;
        let rafId = null;
        let lastTime = 0;
        let endPauseUntil = 0;
        let waitingReset = false;
        let scrollPos = 0;
        let maxScroll = 0;
        const speedPxPerSec = 24;

        const syncButton = () => {
            if (!toggleBtn) {
                return;
            }
            toggleBtn.setAttribute('aria-pressed', userPaused ? 'true' : 'false');
            toggleBtn.textContent = userPaused ? 'Putar' : 'Jeda';
        };

        const stopLoop = () => {
            if (rafId !== null) {
                window.cancelAnimationFrame(rafId);
                rafId = null;
            }
            lastTime = 0;
        };

        const canRun = () =>
            inViewport &&
            !userPaused &&
            !interacting &&
            !document.hidden &&
            !panel?.hidden &&
            !isReducedMotionActive() &&
            maxScroll > 4;

        const measureBounds = () => {
            if (!inViewport || panel?.hidden) {
                return;
            }
            maxScroll = Math.max(0, scroller.scrollHeight - scroller.clientHeight);
            scrollPos = scroller.scrollTop;
        };

        const tick = (now) => {
            if (!canRun()) {
                rafId = null;
                lastTime = 0;
                return;
            }

            if (lastTime === 0) {
                lastTime = now;
                rafId = window.requestAnimationFrame(tick);
                return;
            }

            const dt = Math.min(0.1, (now - lastTime) / 1000);
            lastTime = now;

            if (endPauseUntil > now) {
                rafId = window.requestAnimationFrame(tick);
                return;
            }

            if (waitingReset) {
                waitingReset = false;
                scrollPos = 0;
                scroller.scrollTop = 0;
                endPauseUntil = now + 900;
                rafId = window.requestAnimationFrame(tick);
                return;
            }

            scrollPos += speedPxPerSec * dt;
            if (scrollPos >= maxScroll) {
                scroller.scrollTop = maxScroll;
                waitingReset = true;
                endPauseUntil = now + 1400;
                rafId = window.requestAnimationFrame(tick);
                return;
            }

            scroller.scrollTop = scrollPos;
            rafId = window.requestAnimationFrame(tick);
        };

        const syncLoop = () => {
            if (canRun()) {
                if (rafId === null) {
                    lastTime = 0;
                    rafId = window.requestAnimationFrame(tick);
                }
            } else {
                stopLoop();
            }
        };

        const pauseTemporarily = (ms = 2200) => {
            interacting = true;
            waitingReset = false;
            stopLoop();
            if (resumeTimer) {
                window.clearTimeout(resumeTimer);
            }
            resumeTimer = window.setTimeout(() => {
                scrollPos = scroller.scrollTop;
                interacting = false;
                syncLoop();
            }, ms);
        };

        scroller.addEventListener('mouseenter', () => {
            interacting = true;
            stopLoop();
            if (resumeTimer) {
                window.clearTimeout(resumeTimer);
            }
        });
        scroller.addEventListener('mouseleave', () => {
            scrollPos = scroller.scrollTop;
            interacting = false;
            syncLoop();
        });
        scroller.addEventListener('focusin', () => {
            interacting = true;
            stopLoop();
        });
        scroller.addEventListener('focusout', () => {
            scrollPos = scroller.scrollTop;
            interacting = false;
            syncLoop();
        });
        scroller.addEventListener('wheel', () => pauseTemporarily(2500), { passive: true });
        scroller.addEventListener('touchstart', () => pauseTemporarily(3000), { passive: true });
        scroller.addEventListener('pointerdown', () => pauseTemporarily(3000), { passive: true });

        toggleBtn?.addEventListener('click', () => {
            userPaused = !userPaused;
            scrollPos = scroller.scrollTop;
            syncButton();
            syncLoop();
        });

        document.addEventListener('visibilitychange', syncLoop);
        window.addEventListener('satker:home-tab-change', () => {
            if (panel?.hidden) {
                stopLoop();
            } else if (inViewport) {
                window.requestAnimationFrame(() => {
                    measureBounds();
                    syncLoop();
                });
            }
        });

        window.addEventListener('satker:motion-change', (event) => {
            if (event.detail?.reduced) {
                userPaused = true;
                syncButton();
                stopLoop();
            }
        });

        if ('ResizeObserver' in window) {
            const resizeObserver = new ResizeObserver(() => {
                if (inViewport && !panel?.hidden) {
                    measureBounds();
                    syncLoop();
                }
            });
            resizeObserver.observe(scroller);
        }

        if ('IntersectionObserver' in window) {
            const intersectionObserver = new IntersectionObserver((entries) => {
                const entry = entries[0];
                inViewport = Boolean(entry?.isIntersecting);
                if (inViewport) {
                    window.requestAnimationFrame(() => {
                        measureBounds();
                        syncLoop();
                    });
                } else {
                    stopLoop();
                }
            }, { threshold: 0.1 });
            intersectionObserver.observe(scroller);
        }

        syncButton();
    });
};

const boot = () => {
    initNavigation();
    initPublicCommandSearch();
    initLiveClock();
    initScrollReveal();
    initLinkPrefetch();
    initAccessibilityWidget();
    initHeroSlider();
    initHomeTodayTabs();
    initScheduleTicker();
    initFloatingCctvWidget();
    initReadProgress();
    initSimtepaTabs();
    initNativeDataViews();
    initPostCommentCaptcha();
    initShareCopy();
    initImageErrorFallback();
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot, { once: true });
} else {
    boot();
}
