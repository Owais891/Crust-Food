<?php
/**
 * CRUST FOOD - Contact page.
 * Restaurant info, a safe map-search fallback, and the contact form.
 * Form submission is logged to activity_logs (no DB row needed).
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = db();

/* ---- Handle contact form POST ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $name    = trim($_POST['name'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? 'General Inquiry');
    $message = trim($_POST['message'] ?? '');

    $errors = [];
    if ($name === '') $errors[] = 'Name is required.';
    if ($email === '') $errors[] = 'Email is required.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email address.';
    if ($message === '') $errors[] = 'Message is required.';

    if ($errors) {
        set_flash('error', implode(' ', $errors));
    } else {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO activity_logs (user_id, user_type, action, module, description, ip_address, created_at)
                 VALUES (?, 'customer', ?, 'contact', ?, ?, NOW())"
            );
            $stmt->execute([
                $_SESSION['customer_id'] ?? null,
                'Contact Form Submission',
                sprintf("From: %s <%s> | Subject: %s | Message: %s", $name, $email, $subject, $message),
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);
        } catch (Throwable $e) { /* ignore logging failures */ }

        set_flash('success', 'Thanks for reaching out! We will get back to you within 24 hours.');
        redirect(BASE_URL . '/customer/contact.php');
    }
}

/* ---- Restaurant info from settings ---- */
$restaurantName    = setting('restaurant_name', 'CRUST HOUSE');
$restaurantPhone   = setting('restaurant_phone', '0313-0538880');
$restaurantEmail   = setting('restaurant_email', 'info@crustfood.com');
$restaurantAddress = setting('restaurant_address', 'Main Bazaar Maini, Swabi, Khyber Pakhtunkhwa, Pakistan');
$restaurantPhoneHref = preg_replace('/[^0-9+]/', '', (string)$restaurantPhone);
$restaurantWhatsappUrl = whatsapp_url_from_phone($restaurantPhone);
$mapQuery = rawurlencode($restaurantName . ', ' . $restaurantAddress);
$mapsSearchUrl = 'https://www.google.com/maps/search/?api=1&query=' . $mapQuery;
$directionsUrl = 'https://www.google.com/maps/dir/?api=1&destination=' . $mapQuery;

$page_title = 'Contact';
$active_page = 'contact';
require __DIR__ . '/header.php';
?>

<!-- Page header -->
<section style="background:linear-gradient(135deg,#111 0%,#292929 100%);color:#fff;padding:40px 0;">
    <div class="container">
        <h1 style="font-weight:900;font-size:34px;margin:0;">
            Get In <span style="color:var(--crust-highlight);">Touch</span>
        </h1>
        <p style="color:#c5c5c5;margin:6px 0 0;">Have a question or feedback? We'd love to hear from you.</p>
    </div>
</section>

<!-- Contact info cards -->
<section style="padding:40px 0;background:#fff;">
    <div class="container">
        <div class="row g-3">
            <div class="col-md-4">
                <div class="crust-card" style="height:100%;">
                    <div class="card-body text-center" style="padding:30px 20px;">
                        <div style="width:64px;height:64px;background:var(--crust-light-gray);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;">
                            <i class="fa-solid fa-location-dot" style="font-size:24px;color:var(--crust-yellow-dark);"></i>
                        </div>
                        <h5 style="font-weight:700;">Visit Us</h5>
                        <p style="color:#777;font-size:13px;"><?php echo e($restaurantAddress); ?></p>
                        <a class="btn-outline-crust" href="<?php echo e($mapsSearchUrl); ?>" target="_blank" rel="noopener noreferrer">
                            Search in Google Maps
                        </a>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="crust-card" style="height:100%;">
                    <div class="card-body text-center" style="padding:30px 20px;">
                        <div style="width:64px;height:64px;background:var(--crust-light-gray);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;">
                            <i class="fa-solid fa-phone" style="font-size:24px;color:var(--crust-yellow-dark);"></i>
                        </div>
                        <h5 style="font-weight:700;">Call Us</h5>
                        <p style="color:#777;font-size:13px;">
                            <a href="tel:<?php echo e($restaurantPhoneHref); ?>" style="color:#777;text-decoration:none;"><?php echo e($restaurantPhone); ?></a><br>
                            <a href="mailto:<?php echo e($restaurantEmail); ?>" style="color:#777;text-decoration:none;"><?php echo e($restaurantEmail); ?></a>
                        </p>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="crust-card" style="height:100%;">
                    <div class="card-body text-center" style="padding:30px 20px;">
                        <div style="width:64px;height:64px;background:var(--crust-light-gray);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;">
                            <i class="fa-brands fa-whatsapp" style="font-size:28px;color:var(--crust-yellow-dark);"></i>
                        </div>
                        <h5 style="font-weight:700;">WhatsApp</h5>
                        <p style="color:#777;font-size:13px;">Message CRUST HOUSE for help with your order.</p>
                        <?php if ($restaurantWhatsappUrl): ?>
                            <a class="btn-crust" href="<?php echo e($restaurantWhatsappUrl); ?>" target="_blank" rel="noopener noreferrer">
                                Chat on WhatsApp
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Map + form -->
<section style="padding:30px 0;background:var(--crust-light-gray);">
    <div class="container">
        <div class="row g-4">
            <!-- Map placeholder -->
            <div class="col-lg-6">
                <div class="crust-card" style="height:100%;">
                    <div class="card-header">
                        <h5><i class="fa-solid fa-map me-2" style="color:var(--crust-yellow-dark);"></i>Find Us</h5>
                    </div>
                    <div class="card-body p-0">
                        <div style="background:linear-gradient(135deg,#111 0%,#292929 100%);min-height:320px;display:flex;align-items:center;justify-content:center;color:#fff;position:relative;overflow:hidden;padding:28px;">
                            <div style="position:absolute;inset:0;opacity:.15;background-image:linear-gradient(rgba(245,196,0,.5) 1px,transparent 1px),linear-gradient(90deg,rgba(245,196,0,.5) 1px,transparent 1px);background-size:40px 40px;"></div>
                            <div class="text-center" style="position:relative;z-index:2;">
                                <i class="fa-solid fa-map-location-dot" style="font-size:80px;color:var(--crust-yellow);"></i>
                                <h5 style="color:#fff;margin-top:14px;font-weight:700;"><?php echo e($restaurantName); ?></h5>
                                <p style="color:#c5c5c5;font-size:14px;max-width:300px;margin:0 auto;"><?php echo e($restaurantAddress); ?></p>
                                <p class="mt-3 mb-2" style="color:#f5c400;font-size:13px;">Exact map pin could not be verified; this opens a Google Maps search.</p>
                                <div class="d-flex justify-content-center gap-2 flex-wrap">
                                    <a href="<?php echo e($mapsSearchUrl); ?>" target="_blank" rel="noopener noreferrer" class="btn-crust" style="padding:8px 16px;font-size:13px;">
                                        <i class="fa-solid fa-magnifying-glass-location" aria-hidden="true"></i> Search Maps
                                    </a>
                                    <a href="<?php echo e($directionsUrl); ?>" target="_blank" rel="noopener noreferrer" class="btn-outline-crust" style="padding:8px 16px;font-size:13px;border-color:#f5c400;color:#f5c400;">
                                        <i class="fa-solid fa-diamond-turn-right" aria-hidden="true"></i> Get Directions
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Contact form -->
            <div class="col-lg-6">
                <div class="crust-card">
                    <div class="card-header">
                        <h5><i class="fa-solid fa-paper-plane me-2" style="color:var(--crust-yellow-dark);"></i>Send Us a Message</h5>
                    </div>
                    <div class="card-body">
                        <form method="post" action="<?php echo BASE_URL; ?>/customer/contact.php" data-validate>
                            <?php echo csrf_field(); ?>
                            <?php
                            $cust = current_customer();
                            ?>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Your Name <span class="required">*</span></label>
                                    <input type="text" name="name" class="form-control" data-rules="required" placeholder="John Doe" value="<?php echo e($cust['name'] ?? ''); ?>">
                                    <div data-error-for="name" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Email <span class="required">*</span></label>
                                    <input type="email" name="email" class="form-control" data-rules="required|email" placeholder="you@example.com" value="<?php echo e($cust['email'] ?? ''); ?>">
                                    <div data-error-for="email" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Subject</label>
                                    <select name="subject" class="form-select">
                                        <option>General Inquiry</option>
                                        <option>Order Feedback</option>
                                        <option>Complaint</option>
                                        <option>Suggestion</option>
                                        <option>Catering Request</option>
                                        <option>Other</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Message <span class="required">*</span></label>
                                    <textarea name="message" class="form-control" rows="5" data-rules="required" placeholder="How can we help you?"></textarea>
                                    <div data-error-for="message" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                                </div>
                            </div>
                            <button type="submit" class="btn-crust mt-3" style="padding:12px 28px;">
                                <i class="fa-solid fa-paper-plane"></i> Send Message
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- FAQ -->
<section style="padding:30px 0;background:#fff;">
    <div class="container">
        <div class="text-center mb-4">
            <h2 style="font-weight:800;font-size:28px;">Frequently Asked <span style="color:var(--crust-yellow-dark);">Questions</span></h2>
        </div>
        <div class="row g-3">
            <?php
            $faqs = [
                ['q'=>'What is the minimum order for delivery?', 'a'=>'There is no minimum order, but a flat delivery charge of '.money(setting('delivery_charge',150)).' applies.'],
                ['q'=>'How long does delivery take?', 'a'=>'Most deliveries arrive within 30-45 minutes depending on your location and order size.'],
                ['q'=>'Can I track my order?', 'a'=>'Yes! Use our Track Order page with your order number to see live status updates.'],
                ['q'=>'Do you offer takeaway?', 'a'=>'Yes, you can place an order online and pick it up at our restaurant.'],
            ];
            foreach ($faqs as $faq):
            ?>
            <div class="col-md-6">
                <div class="crust-card" style="height:100%;">
                    <div class="card-body">
                        <h6 style="font-weight:700;color:#111;"><i class="fa-solid fa-circle-question me-2" style="color:var(--crust-yellow-dark);"></i><?php echo e($faq['q']); ?></h6>
                        <p style="color:#777;font-size:13px;margin:6px 0 0;"><?php echo e($faq['a']); ?></p>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php require __DIR__ . '/footer.php'; ?>
