const menuButton = document.querySelector('.menu-toggle');
const menu = document.getElementById('menu');

function closeMenu() {
    menuButton.setAttribute('aria-expanded', 'false');
}

menuButton.hidden = false;
menuButton.addEventListener('click', () => {
    const open = menuButton.getAttribute('aria-expanded') === 'true';
    menuButton.setAttribute('aria-expanded', String(!open));
    if (!open) menu.querySelector('a').focus({ preventScroll: true });
});
menu.addEventListener('click', closeMenu);
document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && menuButton.getAttribute('aria-expanded') === 'true') {
        closeMenu();
        menuButton.focus();
    }
});

const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

function countUp(value, delay) {
    const target = Number(value.textContent);
    // O número original mantém a largura e continua disponível para leitores de tela.
    const tick = document.createElement('span');
    tick.className = 'stat-tick';
    tick.setAttribute('aria-hidden', 'true');
    tick.textContent = '0';
    value.before(tick);

    const start = performance.now() + delay;
    function update(now) {
        const progress = Math.max(0, (now - start) / 1350);
        if (progress >= 1 || reducedMotion.matches) {
            tick.remove();
            value.classList.add('counted');
            return;
        }
        const next = String(Math.round(target * Math.sin(progress * Math.PI / 2)));
        if (tick.textContent !== next) tick.textContent = next;
        requestAnimationFrame(update);
    }
    requestAnimationFrame(update);
}

if (!reducedMotion.matches && 'IntersectionObserver' in window) {
    const observer = new IntersectionObserver(entries => {
        let delay = 0;
        for (const {target, isIntersecting} of entries) {
            if (!isIntersecting) continue;
            observer.unobserve(target);
            if (reducedMotion.matches) continue;
            if (target.matches('.stat-value')) {
                countUp(target, delay);
                delay += 70;
            } else {
                target.classList.add('in-view');
            }
        }
    });
    document.querySelectorAll('.stat-value, .service, .about > *, .logos img')
        .forEach(element => observer.observe(element));
}

const gallery = document.querySelector('.gallery-nav');
if (gallery) {
    const photos = document.querySelectorAll('.slides img');
    const caption = gallery.querySelector('.caption');
    const playback = gallery.querySelector('.playback');
    const slideNumber = gallery.querySelector('.slide-number');
    const progress = gallery.querySelector('.slide-fill').animate([
        { transform: 'scaleX(0)' },
        { transform: 'scaleX(1)' }
    ], { duration: 5000, easing: 'linear', fill: 'both' });
    let current = 0;
    let playing = !reducedMotion.matches;
    let inView = true;

    function syncPlayback() {
        if (playing && inView && !document.hidden) {
            progress.play();
        } else {
            progress.pause();
        }
    }

    function changePhoto(step) {
        photos[current].classList.remove('current');
        current = (current + step + photos.length) % photos.length;
        photos[current].classList.add('current');
        caption.textContent = photos[current].dataset.label;
        slideNumber.textContent = String(current + 1).padStart(2, '0');
        progress.currentTime = 0;
        if (!reducedMotion.matches) {
            caption.animate([
                { opacity: 0, transform: 'translateY(6px)' },
                { opacity: 1, transform: 'translateY(0)' }
            ], { duration: 320, easing: 'ease-out' });
        }
        syncPlayback();
    }

    function setPlayback(enabled) {
        playing = enabled;
        playback.classList.toggle('paused', !playing);
        playback.setAttribute('aria-label', playing ? 'Pausar troca automática' : 'Iniciar troca automática');
        caption.setAttribute('aria-live', playing ? 'off' : 'polite');
        syncPlayback();
    }

    progress.onfinish = () => {
        if (progress.playState === 'finished') changePhoto(1);
    };
    gallery.querySelector('.previous').addEventListener('click', () => changePhoto(-1));
    gallery.querySelector('.next').addEventListener('click', () => changePhoto(1));
    playback.addEventListener('click', () => setPlayback(!playing));
    document.addEventListener('visibilitychange', syncPlayback);
    reducedMotion.addEventListener('change', () => {
        if (reducedMotion.matches) setPlayback(false);
    });
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(([entry]) => {
            inView = entry.isIntersecting;
            syncPlayback();
        });
        observer.observe(gallery.closest('.hero'));
    }
    gallery.hidden = false;
    setPlayback(playing);
}

const form = document.getElementById('orcamento');
if (form) {
    const service = new URLSearchParams(location.search).get('servico');
    const subject = form.elements.namedItem('about');
    if (service && !subject.value && /^[\p{L} -]{1,80}$/u.test(service)) {
        subject.value = service;
    }

    // Sem JavaScript, o POST normal continua usando o mesmo endpoint.
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('button');
        if (button.disabled) return;
        const feedback = document.getElementById('feedback');
        feedback.textContent = '';
        button.disabled = true;
        button.querySelector('span').textContent = 'Enviando…';
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new URLSearchParams(new FormData(form)),
                mode: 'same-origin'
            });
            const confirmation = new URL('agradecimento.html', location.href);
            if (response.ok && response.redirected && response.url === confirmation.href) {
                location.assign(confirmation);
                return;
            }
            const messages = {
                413: 'Sua mensagem ficou muito longa. Reduza o texto e tente novamente.',
                422: 'Confira os campos e o endereço de e-mail antes de enviar novamente.',
                429: 'Limite de envios atingido. Aguarde alguns minutos e tente novamente.'
            };
            feedback.textContent = messages[response.status] ||
                'Não foi possível confirmar o envio. Tente mais tarde ou use o telefone abaixo.';
        } catch {
            feedback.textContent = 'Não foi possível confirmar o envio. Confira sua conexão.';
        } finally {
            button.disabled = false;
            button.querySelector('span').textContent = 'Enviar mensagem';
        }
    });
}
