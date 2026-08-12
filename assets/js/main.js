/**
 * ============================================================
 * STREAMFLIX — Script principal
 * ============================================================
 * Menu mobile, carrosséis, favoritos, toasts, back-to-top.
 */

(() => {
    'use strict';

    document.addEventListener('DOMContentLoaded', () => {
        initMobileMenu();
        initCarousels();
        initFavorites();
        initToasts();
        initBackToTop();
        initUserMenu();
        initActiveNav();
    });

    /* ---------- Menu mobile ---------- */
    function initMobileMenu() {
        const toggle = document.querySelector('.menu-toggle');
        const nav = document.querySelector('.nav-links');

        if (!toggle || !nav) return;

        toggle.addEventListener('click', () => {
            nav.classList.toggle('open');
            toggle.classList.toggle('fa-xmark', nav.classList.contains('open'));
            toggle.classList.toggle('fa-bars', !nav.classList.contains('open'));
        });

        // Fecha o menu ao clicar em um link
        nav.addEventListener('click', (event) => {
            if (event.target.closest('a')) {
                nav.classList.remove('open');
                toggle.classList.remove('fa-xmark');
                toggle.classList.add('fa-bars');
            }
        });
    }

    /* ---------- Carrosséis ---------- */
    function initCarousels() {
        document.querySelectorAll('[data-carousel]').forEach((carousel) => {
            const track = carousel.querySelector('.carousel-track');
            const prevBtn = carousel.querySelector('[data-carousel-prev]');
            const nextBtn = carousel.querySelector('[data-carousel-next]');

            if (!track) return;

            const scrollByCard = () => {
                const card = track.querySelector('.card');
                if (!card) return 0;
                return card.offsetWidth + 16; // card width + gap
            };

            prevBtn?.addEventListener('click', () => {
                track.scrollBy({ left: -scrollByCard(), behavior: 'smooth' });
            });

            nextBtn?.addEventListener('click', () => {
                track.scrollBy({ left: scrollByCard(), behavior: 'smooth' });
            });

            // Suporte a arrastar com mouse
            let isDown = false;
            let startX = 0;
            let scrollLeft = 0;

            track.addEventListener('mousedown', (event) => {
                if (event.button !== 0) return;
                isDown = true;
                startX = event.pageX - track.offsetLeft;
                scrollLeft = track.scrollLeft;
                track.style.cursor = 'grabbing';
                track.style.scrollSnapType = 'none';
            });

            track.addEventListener('mouseleave', () => {
                if (!isDown) return;
                isDown = false;
                track.style.cursor = '';
                track.style.scrollSnapType = '';
            });

            track.addEventListener('mouseup', () => {
                if (!isDown) return;
                isDown = false;
                track.style.cursor = '';
                track.style.scrollSnapType = '';
            });

            track.addEventListener('mousemove', (event) => {
                if (!isDown) return;
                event.preventDefault();
                const x = event.pageX - track.offsetLeft;
                const walk = (x - startX) * 1.2;
                track.scrollLeft = scrollLeft - walk;
            });

            // Esconde o botão "anterior" quando no início
            const updateNavState = () => {
                if (!prevBtn || !nextBtn) return;
                const maxScroll = track.scrollWidth - track.clientWidth;
                prevBtn.style.opacity = track.scrollLeft <= 0 ? '0.35' : '1';
                nextBtn.style.opacity = track.scrollLeft >= maxScroll - 5 ? '0.35' : '1';
            };

            track.addEventListener('scroll', updateNavState, { passive: true });
            window.addEventListener('resize', updateNavState);
            updateNavState();
        });
    }

    /* ---------- Favoritos (toggle via AJAX) ---------- */
    function initFavorites() {
        document.querySelectorAll('[data-favorite-toggle]').forEach((button) => {
            button.addEventListener('click', async (event) => {
                event.preventDefault();
                event.stopPropagation();

                const { contentId, contentType, title } = button.dataset;
                const href = button.dataset.href;

                if (href === 'login') {
                    window.location.href = 'login.php';
                    return;
                }

                try {
                    const response = await fetch('ajax.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: new URLSearchParams({
                            action: 'toggle_favorite',
                            content_id: contentId,
                            content_type: contentType,
                            title: title || '',
                        }),
                    });

                    const data = await response.json();

                    if (data.success) {
                        button.classList.toggle('active', data.isFavorite);
                        button.querySelector('i')?.classList.toggle('fa-solid', data.isFavorite);
                        button.querySelector('i')?.classList.toggle('fa-regular', !data.isFavorite);
                        showToast(data.isFavorite ? 'Adicionado aos favoritos' : 'Removido dos favoritos', 'success');
                    } else {
                        showToast(data.message || 'Erro ao atualizar favorito', 'error');
                    }
                } catch (error) {
                    showToast('Erro de conexão', 'error');
                }
            });
        });
    }

    /* ---------- Toasts ---------- */
    function initToasts() {
        // Cria o container se não existir
        if (!document.querySelector('.toast-container')) {
            const container = document.createElement('div');
            container.className = 'toast-container';
            document.body.appendChild(container);
        }
    }

    function showToast(message, type = 'info') {
        const container = document.querySelector('.toast-container');
        if (!container) return;

        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        toast.textContent = message;
        container.appendChild(toast);

        // Remove após 3.5s
        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transform = 'translateX(30px)';
            setTimeout(() => toast.remove(), 300);
        }, 3500);
    }

    // Expõe showToast globalmente para uso em outras páginas
    window.showToast = showToast;

    /* ---------- Botão back-to-top ---------- */
    function initBackToTop() {
        const button = document.querySelector('.back-to-top');
        if (!button) return;

        const onScroll = () => {
            button.classList.toggle('visible', window.scrollY > 500);
        };

        window.addEventListener('scroll', onScroll, { passive: true });
        button.addEventListener('click', () => {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
        onScroll();
    }

    /* ---------- Menu do usuário ---------- */
    function initUserMenu() {
        const menu = document.querySelector('.user-menu');
        if (!menu) return;

        const toggle = menu.querySelector('.user-avatar');

        toggle.addEventListener('click', (event) => {
            event.stopPropagation();
            menu.classList.toggle('open');
        });

        document.addEventListener('click', (event) => {
            if (!menu.contains(event.target)) {
                menu.classList.remove('open');
            }
        });
    }

    /* ---------- Link ativo na navegação ---------- */
    function initActiveNav() {
        const current = window.location.pathname.split('/').pop().split('?')[0];
        document.querySelectorAll('.nav-links a').forEach((link) => {
            const href = link.getAttribute('href');
            if (href === current) {
                link.classList.add('active');
            }
        });
    }
})();
