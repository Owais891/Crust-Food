        </main>
        <footer class="admin-footer">
            <span><?php echo e(setting('footer_text', '© 2024 CRUST FOOD. All rights reserved.')); ?></span>
            <span>v<?php echo e(APP_VERSION); ?></span>
        </footer>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="<?php echo ASSETS_URL; ?>/js/main.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/main.js'); ?>"></script>
<?php if (!empty($extra_js)): foreach ((array)$extra_js as $src): ?>
<script src="<?php echo $src; ?>"></script>
<?php endforeach; endif; ?>
</body>
</html>
