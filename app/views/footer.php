</main>

<footer class="site-footer">
    <div class="wrap site-footer__inner">
        <p style="margin:0">testbox — учебный проект. Конструктор тестов и опросов.</p>
        <nav aria-label="Документы" class="btn-row" style="gap:1rem">
            <a href="<?= e(url('/privacy')) ?>">Политика обработки данных</a>
            <a href="<?= e(url('/offer')) ?>">Оферта</a>
        </nav>
    </div>
</footer>

<script src="<?= e(asset_url('/assets/app.js')) ?>" defer></script>
<script src="<?= e(asset_url('/assets/take.js')) ?>" defer></script>
</body>
</html>