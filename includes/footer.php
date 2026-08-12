<footer class="site-footer">
    <div class="footer-content">
        <div class="footer-brand">
            <a href="index.php" class="logo">Stream<span>Flix</span></a>
            <p><?= e(SITE_TAGLINE) ?>. Interface dark, leve e moderna com reprodução contínua.</p>
        </div>

        <div class="footer-links">
            <div>
                <h4>Navegação</h4>
                <ul>
                    <li><a href="index.php">Início</a></li>
                    <li><a href="index.php?categoria=filme">Filmes</a></li>
                    <li><a href="index.php?categoria=serie">Séries</a></li>
                    <li><a href="index.php?categoria=anime">Animes</a></li>
                    <li><a href="index.php?categoria=dorama">Doramas</a></li>
                </ul>
            </div>
            <div>
                <h4>TV & Eventos</h4>
                <ul>
                    <li><a href="canais.php">Canais ao vivo</a></li>
                    <li><a href="eventos.php">Eventos esportivos</a></li>
                </ul>
            </div>
            <div>
                <h4>Conta</h4>
                <ul>
                    <?php if (is_logged_in()): ?>
                        <li><a href="perfil.php">Meu perfil</a></li>
                        <li><a href="perfil.php#favoritos">Favoritos</a></li>
                        <li><a href="perfil.php#historico">Histórico</a></li>
                        <li><a href="logout.php">Sair</a></li>
                    <?php else: ?>
                        <li><a href="login.php">Entrar</a></li>
                        <li><a href="cadastro.php">Criar conta</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </div>

    <div class="footer-bottom">
        <p>&copy; <?= date('Y') ?> <?= e(SITE_NAME) ?>. Todos os direitos reservados. Conteúdo fornecido por terceiros.</p>
    </div>
</footer>

<!-- Botão voltar ao topo -->
<button class="back-to-top" aria-label="Voltar ao topo">
    <i class="fas fa-arrow-up"></i>
</button>

<!-- Scripts globais -->
<script src="assets/js/main.js"></script>
<?php if (isset($extraScripts)): ?>
    <?= $extraScripts ?>
<?php endif; ?>

</body>
</html>
