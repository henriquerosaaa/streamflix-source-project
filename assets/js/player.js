/**
 * ============================================================
 * STREAMFLIX — Player customizado & mini player flutuante
 * ============================================================
 * - Controles sobrepostos (tela cheia, play/pause simbólico)
 * - Mini player fixo no canto que continua tocando ao rolar
 * - Registro de histórico via AJAX após alguns segundos
 */

(() => {
    'use strict';

    const PLAYER_CONTAINER_SELECTOR = '.player-container';
    const THRESHOLD_PX = 120; // player precisa sair da tela para miniaturizar

    let mainPlayer = null;
    let mainIframe = null;
    let miniPlayer = null;
    let miniIframe = null;
    let miniClosed = false;

    document.addEventListener('DOMContentLoaded', () => {
        mainPlayer = document.querySelector(PLAYER_CONTAINER_SELECTOR);
        if (!mainPlayer) return;

        mainIframe = mainPlayer.querySelector('iframe');

        initMiniPlayer();
        initHistoryTracking();
    });

    /* ---------- Mini player flutuante ---------- */
    function initMiniPlayer() {
        miniPlayer = document.createElement('div');
        miniPlayer.className = 'mini-player';

        // Botões de controle
        const expandBtn = document.createElement('button');
        expandBtn.className = 'mini-player-expand';
        expandBtn.innerHTML = '<i class="fas fa-expand"></i>';
        expandBtn.title = 'Expandir player';
        expandBtn.setAttribute('aria-label', 'Expandir player');
        expandBtn.setAttribute('tabindex', '0');

        const closeBtn = document.createElement('button');
        closeBtn.className = 'mini-player-close';
        closeBtn.innerHTML = '<i class="fas fa-times"></i>';
        closeBtn.title = 'Fechar mini player';
        closeBtn.setAttribute('aria-label', 'Fechar mini player');
        closeBtn.setAttribute('tabindex', '0');

        // Iframe espelho com as mesmas permissões do principal
        miniIframe = document.createElement('iframe');
        miniIframe.src = mainIframe.src;
        miniIframe.setAttribute('allow', mainIframe.getAttribute('allow') || 'autoplay; fullscreen; encrypted-media; picture-in-picture');
        miniIframe.setAttribute('allowfullscreen', '');
        miniIframe.setAttribute('scrolling', 'no');
        miniIframe.setAttribute('title', 'Mini player');

        miniPlayer.append(expandBtn, closeBtn, miniIframe);
        document.body.appendChild(miniPlayer);

        // Expandir: volta ao player principal e reanima o mini se preciso
        expandBtn.addEventListener('click', () => {
            miniClosed = false;
            if (miniIframe.src.includes('about:blank')) {
                miniIframe.src = mainIframe.src; // restaura a reprodução
            }
            hideMiniPlayer();
            mainPlayer.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });

        // Fechar: oculta e interrompe a reprodução no mini
        closeBtn.addEventListener('click', () => {
            miniClosed = true;
            miniIframe.src = 'about:blank';
            hideMiniPlayer();
        });

        const showMiniPlayer = () => {
            if (miniClosed) return;
            miniPlayer.classList.add('visible');
        };

        const hideMiniPlayer = () => {
            miniPlayer.classList.remove('visible');
        };

        // Observa a visibilidade do player principal
        const handleScroll = () => {
            if (!mainPlayer || miniClosed) return;

            const rect = mainPlayer.getBoundingClientRect();
            const isVisible =
                rect.top < window.innerHeight - THRESHOLD_PX &&
                rect.bottom > THRESHOLD_PX;

            if (!isVisible) {
                showMiniPlayer();
            } else {
                hideMiniPlayer();
            }
        };

        window.addEventListener('scroll', handleScroll, { passive: true });
        window.addEventListener('resize', handleScroll);
        handleScroll();
    }

    /* ---------- Registro de histórico ---------- */
    function initHistoryTracking() {
        if (!mainIframe) return;

        const data = mainIframe.dataset;
        if (!data.userId) return; // apenas usuários logados

        // Título descritivo: conteúdo + temporada/episódio
        let title = data.title || 'Conteúdo';
        if (data.season && data.episode) {
            title += ` — T${data.season} E${data.episode}`;
        }

        // Aguarda 8 segundos antes de registrar (evita abrir/fechar rápido)
        setTimeout(() => {
            fetch('ajax.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'save_history',
                    content_id: data.contentId,
                    content_type: data.contentType || 'filme',
                    season: data.season || '',
                    episode: data.episode || '',
                    title: title,
                }),
            }).catch(() => {
                // Falha silenciosa: histórico é não-crítico
            });
        }, 8000);
    }
})();
