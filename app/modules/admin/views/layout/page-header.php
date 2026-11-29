<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** @var array $context Values passed by Linkix_Admin_View::display(): title, description. */
?>
<div class="wrap linkix-wrap linkix-ui">
    <div class="linkix-hero">
        <div class="linkix-hero-inner">
            <div class="linkix-hero-brand">
                <a class="linkix-hero-logo-link" href="<?php echo esc_url(admin_url('admin.php?page=linkix')); ?>">
                    <img
                        class="linkix-hero-logo"
                        src="<?php echo esc_url(LINKIX_URL . 'assets/logo/linkix-logo.png?ver=' . LINKIX_VERSION); ?>"
                        alt="<?php echo esc_attr__('Linkix by ARN Smart', 'arnsmart-url-manager'); ?>"
                    >
                </a>
            </div>

            <div class="linkix-hero-copy">
                <span class="linkix-hero-kicker"><?php echo esc_html__('ARN Smart URL Manager', 'arnsmart-url-manager'); ?></span>
                <h1><?php echo esc_html((string) ($context['title'] ?? '')); ?></h1>
                <?php if (!empty($context['description'])) : ?>
                    <p><?php echo esc_html((string) $context['description']); ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
