<?php
namespace Olama\Login;
defined('ABSPATH') || exit();
function language()
{
    if (function_exists('olama_erp_language')) return olama_erp_language();
    $v = field('ol_lang', $_GET) ?: field('ol_lang', $_COOKIE);
    return in_array($v, ['ar', 'en'], true) ? $v : config('lang');
}
function copy_text($ar, $en)
{
    return translate(language() === 'ar' ? $ar : $en, 'olama-login');
}
function branding()
{
    $a = field('action', $_REQUEST);
    if (Telemetry::$kind === 'mfa_challenge') {
        $a = 'validate_2fa';
    }
    if (isset($_GET['checkemail'])) {
        $a = 'checkemail';
    }
    $heading = match ($a) {
        'checkemail' => copy_text('تحقق من بريدك الإلكتروني', 'Check your email'),
        'lostpassword', 'retrievepassword' => copy_text('استعادة كلمة المرور', 'Recover your password'),
        'rp', 'resetpass' => copy_text('تعيين كلمة المرور', 'Reset your password'),
        'validate_2fa', 'revalidate_2fa' => copy_text('التحقق بخطوتين', 'Two-step verification'),
        default => config(language()),
    };
    $logo = wp_get_attachment_image_url(config('logo'), 'medium') ?: plugins_url('assets/academy.png', FILE);
    $switch = add_query_arg(
        'ol_lang',
        copy_text('en', 'ar'),
        remove_query_arg(['key', 'login', '_wpnonce', 'token', 'wp-auth-id', 'wp-auth-nonce']),
    );
    if (in_array($a, ['validate_2fa', 'revalidate_2fa'], true)) {
        $switch = add_query_arg('ol_lang', copy_text('en', 'ar'), wp_login_url());
    }
    ob_start();
    ?>
<div class="ol-brand"><img width="190" height="76" src="<?= esc_url($logo) ?>" alt="<?= esc_attr(
    copy_text('أكاديمية علماء المستقبل', 'Future Scientists Academy'),
) ?>">
<?php if (!function_exists('olama_erp_language')): ?><a hreflang="<?= esc_attr(copy_text('en', 'ar')) ?>" href="<?= esc_url($switch) ?>"><?= esc_html(
    copy_text('English', 'العربية'),
) ?></a><?php endif; ?></div>
<h2><?= esc_html($heading) ?></h2>
<?php
if (!$a || $a === 'login' || $a === 'ol_preview'): ?><p class="ol-sub"><?= esc_html(
    copy_text('تسجيل الدخول إلى منصة أكاديمية علماء المستقبل', 'Sign in to Future Scientists Academy'),
) ?></p><?php endif;
return ob_get_clean();
}
function panel()
{
    if (!config('art') || Access::exam()) return;
    echo '<aside class="ol-sky" aria-hidden="true"><strong>' .
        esc_html(copy_text('هنا يبدأ الاكتشاف','Discovery starts here')) . '</strong>';
    readfile(__DIR__.'/../assets/sky.svg');
    $caption = config('caption_' . language());
    if ($caption !== '') echo '<span class="ol-caption">'.esc_html($caption).'</span>';
    echo '</aside>';
}
function assistance()
{
    echo '<div class="ol-help" id="ol-help" tabindex="-1"><p>'.esc_html(config('support_' . language())).'</p>';
    foreach (['whatsapp','call'] as $key) {
        $number = config($key);
        if (!preg_match('/^\+[1-9][0-9]{6,14}$/D',$number)) continue;
        $wa = $key==='whatsapp';
        echo '<a rel="noreferrer" href="'.esc_url($wa ? 'https://wa.me/'.substr($number,1) : 'tel:'.$number).'">' .
            esc_html($wa ? copy_text('واتساب','WhatsApp') : copy_text('اتصل بنا','Call us')).'</a>';
    }
    if (in_array(field('action', $_REQUEST), ['', 'login', 'ol_preview'], true) && !isset($_GET['checkemail'])) {
        echo '<p><a class="ol-recover" href="'.esc_url(wp_lostpassword_url()).'">'.
            esc_html(copy_text('استعادة كلمة المرور للحسابات المؤهلة','Reset password for eligible accounts')).'</a></p>';
    }
    echo '</div>';
}
add_action('init', function () {
    if (!function_exists('olama_erp_language') && in_array(field('ol_lang', $_GET), ['ar', 'en'], true) && !headers_sent()) {
        setcookie('ol_lang', language(), [
            'path' => COOKIEPATH ?: '/',
            'secure' => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
});
add_action('login_init', function () {
    if (!live() || (defined('OLAMA_LOGIN_NATIVE') && OLAMA_LOGIN_NATIVE) ||
        isset($_GET['ol_native']) || isset($_REQUEST['interim-login'])) {
        return;
    }
    nocache_headers();
    switch_to_locale(copy_text('ar', 'en_US'));
    add_filter(
        'language_attributes',
        fn() => 'lang="' . copy_text('ar', 'en') . '" dir="' . copy_text('rtl', 'ltr') . '"',
    );
    add_filter('lost_password_html_link', static function ($link) {
        if (!in_array(field('action', $_REQUEST), ['', 'login'], true)) return $link;
        return '<a class="ol-support-link" href="#ol-help">'.
            esc_html(copy_text('هل تحتاج إلى مساعدة في تسجيل الدخول؟','Need help signing in?')).'</a>';
    });
    add_filter('gettext_with_context', static function ($value, $text, $context, $domain) {
        return $domain === 'default' && $context === 'site' && $text === '&larr; Go to %s'
            ? copy_text('&rarr; الانتقال إلى %s', $text) : $value;
    }, 20, 4);
    add_filter('login_display_language_dropdown', '__return_false');
    add_filter('login_remember_me_help_text', '__return_empty_string');
    add_filter(
        'gettext',
        function ($v, $s, $domain) {
            if ($domain === 'two-factor' && language() === 'ar') {
                return match ($s) {
                    'Enter a recovery code.' => 'أدخل أحد رموز الاسترداد.',
                    'Recovery Code:' => 'رمز الاسترداد',
                    'Verification Code:' => 'رمز التحقق',
                    'Verify' => 'تحقق',
                    default => $v,
                };
            }
            if ($domain !== 'default') {
                return $v;
            }
            return match ($s) {
                'Show password' => copy_text('إظهار كلمة المرور', 'Show password'),
                'Hide password' => copy_text('إخفاء كلمة المرور', 'Hide password'),
                'Username or Email Address' => copy_text(
                    'اسم المستخدم أو رقم العائلة',
                    'Username or family number',
                ),
                'Password' => copy_text('كلمة المرور', 'Password'),
                'Remember Me' => copy_text('تذكرني', 'Remember me'),
                'Log In', 'Log in' => copy_text('تسجيل الدخول', 'Sign in'),
                'Lost your password?' => copy_text('نسيت كلمة المرور؟', 'Forgot your password?'),
                'Get New Password' => copy_text('إرسال رابط الاستعادة', 'Send recovery link'),
                'New password' => copy_text('كلمة المرور الجديدة', 'New password'),
                'Save Password' => copy_text('حفظ كلمة المرور', 'Save password'),
                'Generate Password' => copy_text('اقتراح كلمة مرور', 'Generate password'),
                'Your password has been reset.' => copy_text(
                    'تم تغيير كلمة المرور بنجاح.',
                    'Your password has been reset.',
                ),
                'Please enter your username or email address. You will receive an email message with instructions on how to reset your password.'
                    => copy_text(
                    'أدخل اسم المستخدم أو البريد الإلكتروني لتلقّي رابط الاستعادة.',
                    'Enter your username or email to request a recovery link.',
                ),
                'Enter your new password below or generate one.' => copy_text(
                    'اختر كلمة مرور جديدة أو اطلب اقتراحاً.',
                    'Choose or generate a new password.',
                ),
                'Check your email for the confirmation link, then visit the <a href="%s">login page</a>.'
                    => copy_text(
                    'إذا كان الحساب مؤهلاً فستصلك رسالة. <a href="%s">العودة لتسجيل الدخول</a>',
                    'If eligible, you will receive an email. <a href="%s">Return to sign in</a>',
                ),
                default => $v,
            };
        },
        20,
        3,
    );
    add_filter(
        'login_errors',
        function ($error) {
            if (field('action', $_REQUEST) === 'lostpassword') {
                if (in_array(field('error', $_GET), ['invalidkey', 'expiredkey'], true)) {
                    return copy_text(
                        'الرابط غير صالح أو منتهي الصلاحية. اطلب رابطاً جديداً.',
                        'Invalid or expired link. Request another link.',
                    );
                }
                return copy_text(
                    'إذا كان الحساب مؤهلاً فستصلك رسالة.',
                    'If eligible, you will receive an email.',
                );
            }
            return Access::loginMessage();
        },
        PHP_INT_MAX,
    );
    add_filter('login_body_class', function ($list) {
        $list[] = 'ol-academy';
        if (!config('art') || Access::exam()) $list[] = 'ol-plain';
        return $list;
    });
    add_action(
        'login_enqueue_scripts',
        function () {
            wp_enqueue_style('ol-login', plugins_url('assets/login.css', FILE), ['login'], VERSION);
            wp_add_inline_style(
                'ol-login',
                'body.ol-academy{--accent:' . sanitize_hex_color(config('color')) . '}',
            );
            wp_enqueue_script('ol-login', plugins_url('assets/login.js', FILE), [], VERSION, true);
        },
        999,
    );
    $hint = static function () {
        echo '<small class="ol-digit" id="ol-digit">'.esc_html(copy_text('يمكنك كتابة الرقم بالعربية أو الإنجليزية: ١٠٠١ أو 1001','Arabic or English digits both work: ١٠٠١ or 1001')).'</small>';
    };
    add_action('login_form',$hint);
    add_action('lostpassword_form',$hint);
    add_action('login_header', __NAMESPACE__ . '\\panel');
    add_filter('login_message', fn($msg) => branding() . $msg);
    add_action('login_footer', __NAMESPACE__ . '\\assistance');
});
add_shortcode('olama_login', function () {
    if (!live() && !current_user_can('manage_options')) {
        return '';
    }
    if (!headers_sent()) {
        nocache_headers();
    }
    if (is_user_logged_in()) {
        return '<a href="' .
            esc_url(wp_logout_url()) .
            '">' .
            esc_html(copy_text('تسجيل الخروج', 'Sign out')) .
            '</a>';
    }
    $url = wp_login_url(get_permalink());
    return '<a class="ol-signin" href="' .
        esc_url($url) .
        '">' .
        esc_html(copy_text('تسجيل الدخول', 'Sign in')) .
        '</a>';
});
add_action('template_redirect', function () {
    if (
        live() &&
        is_singular() &&
        !is_user_logged_in() &&
        has_shortcode(get_post()->post_content, 'olama_login')
    ) {
        nocache_headers();
        $requested = field('redirect_to', $_GET);
        wp_safe_redirect(wp_login_url(Access::safe($requested) ? $requested : ''));
        exit();
    }
});
add_action('admin_post_ol_preview', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden');
    }
    nocache_headers();
    ?>
<!doctype html>
<html lang="<?= esc_attr(language()) ?>" dir="<?= esc_attr(copy_text('rtl', 'ltr')) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= esc_html(copy_text('معاينة تسجيل الدخول','Sign-in preview')) ?></title>
    <link rel="stylesheet" href="<?= esc_url(plugins_url('assets/login.css?v='.VERSION, FILE)) ?>">
</head>
<body class="login ol-academy ol-preview<?= !config('art') || Access::exam() ? ' ol-plain' : '' ?>" style="--accent:<?= esc_attr(config('color')) ?>">
<?php panel(); ?>
<main id="login">
    <?= branding() ?>
    <fieldset disabled>
        <form id="loginform" autocomplete="off">
            <p><label for="user_login"><?= esc_html(copy_text('اسم المستخدم أو رقم العائلة','Username or family number')) ?></label>
            <input id="user_login" class="input" type="text"></p>
            <small class="ol-digit"><?= esc_html(copy_text('يمكنك كتابة الرقم بالعربية أو الإنجليزية: ١٠٠١ أو 1001','Arabic or English digits both work: ١٠٠١ or 1001')) ?></small>
            <div class="user-pass-wrap"><label for="user_pass"><?= esc_html(copy_text('كلمة المرور','Password')) ?></label>
                <div class="wp-pwd"><input id="user_pass" class="input" type="password">
                    <button class="button wp-hide-pw" type="button" aria-hidden="true"><span class="dashicons"></span></button>
                </div>
            </div>
            <p class="forgetmenot"><input type="checkbox" id="rememberme"><label for="rememberme"><?= esc_html(copy_text('تذكرني','Remember me')) ?></label>
            <a class="ol-support-link" href="#ol-help"><?= esc_html(copy_text('هل تحتاج إلى مساعدة في تسجيل الدخول؟','Need help signing in?')) ?></a></p>
            <input id="wp-submit" type="button" value="<?= esc_attr(copy_text('تسجيل الدخول','Sign in')) ?>">
        </form>
    </fieldset>
</main>
<?php assistance(); ?>
</body></html>
<?php exit();
});
