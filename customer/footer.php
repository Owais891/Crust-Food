</main>
<?php
$siteName = setting('restaurant_name', 'CRUST HOUSE');
$sitePhone = setting('restaurant_phone', '0313-0538880');
$sitePhoneHref = preg_replace('/[^0-9+]/', '', (string)$sitePhone);
$siteWhatsappUrl = whatsapp_url_from_phone($sitePhone);
$footerCategories = db()->query("SELECT id, name FROM categories WHERE status = 'active' ORDER BY sort_order, name")->fetchAll();
?>
<footer class="site-footer">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4 col-md-6">
                <div class="footer-brand">
                    <span class="logo-icon"><i class="fa-solid fa-pizza-slice"></i></span>
                    <span><?php echo e($siteName); ?></span>
                </div>
                <p style="font-size:14px;line-height:1.7;"><?php echo e(setting('restaurant_tagline','Something Special')); ?></p>
                <p style="font-size:14px;"><i class="fa-solid fa-location-dot me-2" style="color:var(--crust-highlight)" aria-hidden="true"></i><?php echo e(setting('restaurant_address','Main Bazaar Maini, Swabi, Khyber Pakhtunkhwa, Pakistan')); ?></p>
                <p style="font-size:14px;"><i class="fa-solid fa-phone me-2" style="color:var(--crust-highlight)" aria-hidden="true"></i><a href="tel:<?php echo e($sitePhoneHref); ?>"><?php echo e($sitePhone); ?></a></p>
            </div>
            <div class="col-lg-2 col-md-6">
                <h6>Quick Links</h6>
                <a href="<?php echo BASE_URL; ?>/customer/index.php">Home</a>
                <a href="<?php echo BASE_URL; ?>/customer/menu.php">Full Menu</a>
                <a href="<?php echo BASE_URL; ?>/customer/menu.php#deals">Deals & Combos</a>
                <a href="<?php echo BASE_URL; ?>/customer/tracking.php">Track Order</a>
            </div>
            <div class="col-lg-2 col-md-6">
                <h6>Categories</h6>
                <?php foreach ($footerCategories as $category): ?>
                    <a href="<?php echo BASE_URL; ?>/customer/menu.php?cat=<?php echo (int)$category['id']; ?>"><?php echo e($category['name']); ?></a>
                <?php endforeach; ?>
            </div>
            <div class="col-lg-4 col-md-6">
                <h6>Follow Us</h6>
                <div class="social-icons">
                    <a href="<?php echo e(setting('facebook','#')); ?>" aria-label="Facebook"><i class="fa-brands fa-facebook-f" aria-hidden="true"></i></a>
                    <a href="<?php echo e(setting('instagram','#')); ?>" aria-label="Instagram"><i class="fa-brands fa-instagram" aria-hidden="true"></i></a>
                    <a href="<?php echo e(setting('twitter','#')); ?>" aria-label="Twitter"><i class="fa-brands fa-twitter" aria-hidden="true"></i></a>
                    <?php if ($siteWhatsappUrl): ?>
                        <a href="<?php echo e($siteWhatsappUrl); ?>" target="_blank" rel="noopener noreferrer" aria-label="Chat with us on WhatsApp"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i></a>
                    <?php endif; ?>
                </div>
                <a class="d-inline-flex align-items-center gap-2 mt-4" href="<?php echo BASE_URL; ?>/customer/contact.php">
                    <i class="fa-solid fa-location-dot" aria-hidden="true"></i> Contact & Location
                </a>
            </div>
        </div>
        <div class="footer-bottom">
            <?php echo e(setting('footer_text','© CRUST HOUSE. All rights reserved.')); ?>
        </div>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?php echo ASSETS_URL; ?>/js/main.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/main.js'); ?>"></script>
<script src="<?php echo ASSETS_URL; ?>/js/validation.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/validation.js'); ?>"></script>
<script>var BASE_URL = '<?php echo BASE_URL; ?>'; var CSRF_TOKEN = '<?php echo csrf_token(); ?>';</script>
</body>
</html>
