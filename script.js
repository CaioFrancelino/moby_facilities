// Script para animações e interatividade

document.addEventListener('DOMContentLoaded', function() {
    // Animação suave de scroll para links internos
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            document.getElementById(this.hash.slice(1))?.scrollIntoView({
                behavior: 'smooth'
            });
        });
    });

    // Botões de chamada para ação
    const ctaButtons = document.querySelectorAll('button.cta-button, button.footer-button, button.green-button');
    ctaButtons.forEach(button => {
        button.addEventListener('click', function() {
            // Redirecionar para a página de contato
            window.location.href = '/contact.html';
        });
    });

    document.querySelector('.cta-button-contact')?.addEventListener('click', () => {
        document.querySelector('.orcamento-section')?.scrollIntoView({ behavior: 'smooth' });
    });

    // Animação de fade-in para elementos quando são visíveis no scroll
    const animateOnScroll = function() {
        const elements = document.querySelectorAll('.stat-item, .service-item, .excellence-item, .testimonial');
        
        elements.forEach(element => {
            const elementTop = element.getBoundingClientRect().top;
            const windowHeight = window.innerHeight;
            
            if (elementTop < windowHeight - 100) {
                element.style.opacity = '1';
                element.style.transform = 'translateY(0)';
            }
        });
    };

    // Inicializar estilos para animação
    const elementsToAnimate = document.querySelectorAll('.stat-item, .service-item, .excellence-item, .testimonial');
    elementsToAnimate.forEach(element => {
        element.style.opacity = '0';
        element.style.transform = 'translateY(20px)';
        element.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
    });

    // Executar animação no carregamento e no scroll
    window.addEventListener('scroll', animateOnScroll);
    animateOnScroll(); // Executar uma vez no carregamento
});

document.addEventListener("DOMContentLoaded", () => {
    const counters = document.querySelectorAll('.counter');
    if (!counters.length) return;
    const duration = 2000; // Duration of the animation in milliseconds

    const animateCounters = () => {
        counters.forEach(counter => {
            const target = +counter.getAttribute('data-target');
            const start = 0;
            const startTime = performance.now();

            const updateCount = (currentTime) => {
                const elapsedTime = currentTime - startTime;
                const progress = Math.min(elapsedTime / duration, 1); // Ensure progress doesn't exceed 1
                const easeInOut = progress < 0.5
                    ? 2 * progress * progress
                    : -1 + (4 - 2 * progress) * progress; // Ease-in-out formula
                const currentValue = Math.ceil(start + (target - start) * easeInOut);

                counter.innerText = `+${currentValue}`;

                if (progress < 1) {
                    requestAnimationFrame(updateCount);
                } else {
                    counter.innerText = `+${target}`;
                }
            };

            requestAnimationFrame(updateCount);
        });
    };

    const isInViewport = (element) => {
        const rect = element.getBoundingClientRect();
        return (
            rect.top >= 0 &&
            rect.left >= 0 &&
            rect.bottom <= (window.innerHeight || document.documentElement.clientHeight) &&
            rect.right <= (window.innerWidth || document.documentElement.clientWidth)
        );
    };

    const onScroll = () => {
        counters.forEach(counter => {
            if (isInViewport(counter)) {
                animateCounters();
                window.removeEventListener('scroll', onScroll);
            }
        });
    };

    window.addEventListener('scroll', onScroll);
});
