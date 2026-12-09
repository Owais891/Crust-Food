</main>
<footer class="site-footer">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4 col-md-6">
                <div class="footer-brand">
                    <span class="logo-icon"><i class="fa-solid fa-pizza-slice"></i></span>
                    <span>CRUST<span style="color:var(--crust-highlight)">FOOD</span></span>
                </div>
                <p style="font-size:14px;line-height:1.7;"><?php echo e(setting('restaurant_tagline','Premium Fast Food Restaurant')); ?></p>
                <p style="font-size:14px;"><i class="fa-solid fa-location-dot me-2" style="color:var(--crust-highlight)" aria-hidden="true"></i><?php echo e(setting('restaurant_address','Karachi, Pakistan')); ?></p>
                <p style="font-size:14px;"><i class="fa-solid fa-phone me-2" style="color:var(--crust-highlight)" aria-hidden="true"></i><?php echo e(setting('restaurant_phone')); ?></p>
            </div>
            <div class="col-lg-2 col-md-6">
                <h6>Quick Links</h6>
                <a href="<?php echo BASE_URL; ?>/customer/index.php">Home</a>
                <a href="<?php echo BASE_URL; ?>/customer/menu.php">Full Menu</a>
                <a href="<?php echo BASE_URL; ?>/customer/menu.php?cat=8">Deals & Combos</a>
                <a href="<?php echo BASE_URL; ?>/customer/tracking.php">Track Order</a>
            </div>
            <div class="col-lg-2 col-md-6">
                <h6>Categories</h6>
                <a href="<?php echo BASE_URL; ?>/customer/menu.php?cat=1">Burgers</a>
                <a href="<?php echo BASE_URL; ?>/customer/menu.php?cat=2">Pizza</a>
                <a href="<?php echo BASE_URL; ?>/customer/menu.php?cat=4">Fried Chicken</a>
                <a href="<?php echo BASE_URL; ?>/customer/menu.php?cat=7">Drinks</a>
            </div>
            <div class="col-lg-4 col-md-6">
                <h6>Follow Us</h6>
                <div class="social-icons">
                    <a href="<?php echo e(setting('facebook','#')); ?>" aria-label="Facebook"><i class="fa-brands fa-facebook-f" aria-hidden="true"></i></a>
                    <a href="<?php echo e(setting('instagram','#')); ?>" aria-label="Instagram"><i class="fa-brands fa-instagram" aria-hidden="true"></i></a>
                    <a href="<?php echo e(setting('twitter','#')); ?>" aria-label="Twitter"><i class="fa-brands fa-twitter" aria-hidden="true"></i></a>
                    <a href="#" aria-label="WhatsApp"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i></a>
                </div>
                <h6 class="mt-4">Opening Hours</h6>
                <p style="font-size:14px;"><?php echo e(setting('opening_time','11:00')); ?> - <?php echo e(setting('closing_time','23:59')); ?> Daily</p>
            </div>
        </div>
        <div class="footer-bottom">
            <?php echo e(setting('footer_text','© 2024 CRUST FOOD. All rights reserved.')); ?>
        </div>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?php echo ASSETS_URL; ?>/js/main.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/main.js'); ?>"></script>
<script src="<?php echo ASSETS_URL; ?>/js/validation.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/validation.js'); ?>"></script>
<script>var BASE_URL = '<?php echo BASE_URL; ?>'; var CSRF_TOKEN = '<?php echo csrf_token(); ?>';</script>
</body>
</html>
