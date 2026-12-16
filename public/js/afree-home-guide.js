(() => {
    const menuToggle = document.querySelector('[data-home-nav-toggle]');
    if (menuToggle) {
        const menu = document.getElementById(menuToggle.getAttribute('aria-controls'));
        const compact = window.matchMedia('(max-width: 760px)');
        let expanded = false;
        const renderMenu = () => {
            menuToggle.hidden = !compact.matches;
            if (compact.matches && !expanded && menu.contains(document.activeElement)) menuToggle.focus();
            menu.hidden = compact.matches && !expanded;
            menuToggle.setAttribute('aria-expanded', String(expanded));
            menuToggle.textContent = expanded ? 'Fermer le menu' : 'Ouvrir le menu';
        };
        menuToggle.addEventListener('click', () => {
            expanded = !expanded;
            renderMenu();
        });
        compact.addEventListener('change', renderMenu);
        renderMenu();
    }

    const carousel = document.querySelector('[data-home-carousel]');
    if (!carousel) return;

    const panels = carousel.querySelector('[data-carousel-panels]');
    const slides = [...panels.querySelectorAll('[data-workflow]')];
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const canHover = window.matchMedia('(hover: hover)');
    const help = slides.map((slide) => {
        const button = slide.querySelector('[data-workflow-help]');
        const description = slide.querySelector('[data-workflow-help-text]');
        let timer;
        let pinned = false;
        const reveal = (visible) => {
            description.hidden = !visible;
            button.setAttribute('aria-expanded', String(visible));
        };
        const cancel = () => clearTimeout(timer);
        const hide = () => {
            cancel();
            if (!pinned) reveal(false);
        };
        button.hidden = false;
        reveal(false);
        button.addEventListener('click', () => {
            cancel();
            pinned = !pinned && description.hidden;
            reveal(pinned);
        });
        slide.addEventListener('pointerenter', (event) => {
            if (!canHover.matches || event.pointerType === 'touch' || pinned) return;
            cancel();
            timer = setTimeout(() => reveal(true), 1000);
        });
        slide.addEventListener('pointerleave', hide);
        slide.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape' || description.hidden) return;
            pinned = false;
            hide();
        });
        return () => {
            pinned = false;
            hide();
        };
    });

    if (slides.length < 2) return;

    const controls = carousel.querySelector('[data-carousel-controls]');
    const navigation = carousel.querySelector('[data-carousel-navigation]');
    const pause = carousel.querySelector('[data-carousel-pause]');
    const all = carousel.querySelector('[data-carousel-all]');
    const previous = carousel.querySelector('[data-carousel-prev]');
    const next = carousel.querySelector('[data-carousel-next]');
    const position = carousel.querySelector('[data-carousel-position]');
    const status = carousel.querySelector('[data-carousel-status]');

    let index = 0;
    let allVisible = false;
    let explicitlyPaused = false;
    let hoverPaused = false;
    let focusPaused = false;
    let inView = !('IntersectionObserver' in window);
    let timer;

    const scheduleRotation = () => {
        clearTimeout(timer);
        if (allVisible || reducedMotion.matches || explicitlyPaused || hoverPaused || focusPaused || !inView || document.hidden) return;
        timer = setTimeout(() => {
            index = (index + 1) % slides.length;
            render();
            scheduleRotation();
        }, 3000);
    };

    const render = (announce = false) => {
        panels.dataset.carouselView = allVisible ? 'all' : 'single';
        slides.forEach((slide, i) => {
            const inactive = !allVisible && i !== index;
            slide.inert = inactive;
            if (inactive) {
                slide.setAttribute('aria-hidden', 'true');
                help[i]();
            } else {
                slide.removeAttribute('aria-hidden');
            }
            if (!allVisible && !inactive) {
                slide.dataset.carouselCurrent = 'true';
            } else {
                delete slide.dataset.carouselCurrent;
            }
        });
        navigation.hidden = allVisible;
        pause.hidden = allVisible || reducedMotion.matches;
        pause.textContent = explicitlyPaused ? 'Relancer le défilement' : 'Mettre le défilement en pause';
        all.textContent = allVisible ? 'Revenir au défilement' : 'Tous les parcours';
        position.textContent = `${index + 1} / ${slides.length}`;
        if (announce && !allVisible) {
            status.textContent = `Parcours ${index + 1} sur ${slides.length} : ${slides[index].querySelector('h3').textContent}`;
        }
    };

    const move = (step) => {
        explicitlyPaused = true;
        index = (index + step + slides.length) % slides.length;
        render(true);
        scheduleRotation();
    };

    pause.addEventListener('click', () => {
        explicitlyPaused = !explicitlyPaused;
        render();
        scheduleRotation();
    });
    all.addEventListener('click', () => {
        allVisible = !allVisible;
        render(true);
        scheduleRotation();
    });
    previous.addEventListener('click', () => move(-1));
    next.addEventListener('click', () => move(1));
    carousel.addEventListener('pointerenter', (event) => {
        if (!canHover.matches || event.pointerType === 'touch') return;
        hoverPaused = true;
        scheduleRotation();
    });
    carousel.addEventListener('pointerleave', () => {
        hoverPaused = false;
        scheduleRotation();
    });
    carousel.addEventListener('focusin', () => {
        focusPaused = true;
        scheduleRotation();
    });
    carousel.addEventListener('focusout', (event) => {
        focusPaused = carousel.contains(event.relatedTarget);
        scheduleRotation();
    });
    reducedMotion.addEventListener('change', () => {
        render();
        scheduleRotation();
    });
    document.addEventListener('visibilitychange', scheduleRotation);
    if ('IntersectionObserver' in window) {
        new IntersectionObserver(([entry]) => {
            inView = entry.isIntersecting;
            scheduleRotation();
        }, { threshold: .1 }).observe(carousel);
    }
    controls.hidden = false;
    render();
    scheduleRotation();
})();
