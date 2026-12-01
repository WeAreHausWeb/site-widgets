<?php namespace Webien\Site\Core;

/**
 * Feature switchboard: every feature in this plugin is registered here, can be switched off in
 * wp-admin without deleting anything, and documents itself.
 *
 * A feature is one folder in src/ that a person would name: a widget, an integration, a query
 * family, an admin tool. Register it in index.php:
 *
 *     Features::add('hero-slider', 'Hero slider', function () {
 *         add_action('elementor/widgets/register', function ($widgets) {
 *             $widgets->register(new \Webien\Site\HeroSlider\Widget());
 *         });
 *     }, 'Slider for the start page hero.');
 *
 * The callback runs while the plugin loads, so it should only add hooks. Work done at load time
 * runs on every request, and a fatal there takes the whole site down.
 *
 * WHERE THE SCREEN LIVES
 * Under the Haus menu when haus-wp-setup is installed, and under Settings when it is not. The
 * markup carries haus-wp-setup's own class names; that plugin enqueues its admin stylesheet on
 * every admin screen, so the page is styled by it whenever it is there. Without it the same
 * markup falls back to plain WordPress admin styling: the classes go unmatched, the toggle is an
 * ordinary checkbox, and nothing is lost but the polish.
 */
final class Features
{
    const OPTION = 'webien_site_features_off';
    const PAGE   = 'site-features';

    /** haus-wp-setup's own top-level menu slug, used as the parent when that plugin is present. */
    const HAUS_PARENT = 'haus-wp-setup';

    /** @var array<string, array{title: string, description: string}> */
    private static $features = [];

    private static $adminHooked = false;

    /**
     * Register a feature and boot it unless it is switched off.
     */
    public static function add(string $slug, string $title, callable $boot, string $description = ''): void
    {
        self::$features[$slug] = ['title' => $title, 'description' => $description];

        if (self::enabled($slug)) {
            $boot();
        }

        if (!self::$adminHooked) {
            self::$adminHooked = true;
            // Priority 11: haus-wp-setup registers its own menu at the default 10, so by now the
            // parent exists. At 10 the two would race and the submenu would sometimes be dropped.
            add_action('admin_menu', [self::class, 'menu'], 11);
            add_action('admin_menu', [self::class, 'renameParentBacklink'], 12);
            add_action('admin_post_webien_site_features', [self::class, 'save']);
        }
    }

    public static function enabled(string $slug): bool
    {
        return !in_array($slug, (array) get_option(self::OPTION, []), true);
    }

    /** @return array<string, array{title: string, description: string}> */
    public static function all(): array
    {
        return self::$features;
    }

    /**
     * haus-wp-setup's menu slug when that plugin is active, otherwise null.
     *
     * Read from the plugin's own constant and class rather than from the admin menu, so the
     * answer is the same on admin-post.php — where no menu is ever built — as it is on the
     * screen itself. Both halves have to agree or the redirect after saving goes nowhere.
     */
    public static function parentSlug(): ?string
    {
        if (!defined('HAUS_WP_SETUP_VERSION')) {
            return null;
        }

        if (class_exists('\\HausWpSetup\\Admin\\Dashboard_Page')
            && defined('\\HausWpSetup\\Admin\\Dashboard_Page::MENU_SLUG')) {
            return (string) constant('\\HausWpSetup\\Admin\\Dashboard_Page::MENU_SLUG');
        }

        return self::HAUS_PARENT;
    }

    public static function pageUrl(array $args = []): string
    {
        $parent = self::parentSlug();
        $base = null === $parent ? 'options-general.php' : 'admin.php';

        return add_query_arg(array_merge(['page' => self::PAGE], $args), admin_url($base));
    }

    public static function menu(): void
    {
        $title  = __('Site features', 'webien');
        $parent = self::parentSlug();

        if (null === $parent) {
            add_options_page($title, $title, 'manage_options', self::PAGE, [self::class, 'render']);
            return;
        }

        add_submenu_page($parent, $title, $title, 'manage_options', self::PAGE, [self::class, 'render']);
    }

    /**
     * Name the back-link WordPress puts above this page.
     *
     * The moment anything adds a submenu to a top-level menu, WordPress copies that menu's own
     * title into the first submenu slot (wp-admin/includes/plugin.php, in add_submenu_page).
     * haus-wp-setup had no submenus until this plugin added one, so the copy is this plugin's
     * side effect to clean up: "Haus > Haus > Site features" reads as a glitch.
     *
     * Only `$submenu` is touched, never `$menu`, so the top-level item keeps its own name. And
     * only while the first item is still that verbatim copy — the day haus-wp-setup registers a
     * first item with a label of its own, this leaves it alone.
     */
    public static function renameParentBacklink(): void
    {
        global $menu, $submenu;

        $parent = self::parentSlug();

        if (null === $parent || empty($submenu[$parent][0])) {
            return;
        }

        $first = $submenu[$parent][0];

        if (($first[2] ?? null) !== $parent) {
            return;
        }

        foreach ((array) $menu as $item) {
            if (($item[2] ?? null) === $parent && ($item[0] ?? null) === ($first[0] ?? null)) {
                $submenu[$parent][0][0] = __('Haus setup', 'webien');
                return;
            }
        }
    }


    public static function render(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $off = (array) get_option(self::OPTION, []);

        // Without haus-wp-setup there is no stylesheet behind the haus-* class names, so the page
        // borrows WordPress's own: `postbox` for the box chrome, `notice` for the saved message.
        // Core does the chrome, admin.css does the rhythm inside it. One markup, two skins.
        $standalone = null === self::parentSlug();
        $solo = static function (string $core) use ($standalone): string {
            return $standalone ? ' ' . $core : '';
        };
        ?>
        <div class="wrap haus-wp-setup webien-site-features<?php echo $standalone ? ' webien-site-features--standalone' : ''; ?>">

            <div class="haus-wp-setup-header">
                <div class="haus-wp-setup-header__inner">
                    <div class="haus-wp-setup-header__top">
                        <div class="haus-wp-setup-header__copy">
                            <h1><?php echo esc_html__('Site features', 'webien'); ?></h1>
                            <p><?php echo esc_html__('Allt som sajtens eget plugin lägger till. Stänger du av en funktion slutar dess kod laddas; ingenting raderas.', 'webien'); ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="haus-wp-setup-layout">
                <div class="haus-wp-setup-layout__main">

                    <?php if (isset($_GET['saved'])) : ?>
                        <div class="haus-wp-setup-status is-success<?php echo $solo('notice notice-success inline'); ?>">
                            <p><?php echo esc_html__('Sparat.', 'webien'); ?></p>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <?php wp_nonce_field('webien_site_features'); ?>
                        <input type="hidden" name="action" value="webien_site_features">

                        <div class="haus-wp-setup-card<?php echo $solo('postbox'); ?>">
                            <div class="haus-wp-setup-card__head">
                                <h2><?php echo esc_html__('Funktioner', 'webien'); ?></h2>
                                <p><?php echo esc_html__('En rad per mapp i src/.', 'webien'); ?></p>
                            </div>

                            <div class="haus-wp-setup-card__body">
                                <?php if (!self::$features) : ?>
                                    <div class="haus-wp-setup-row">
                                        <div class="haus-wp-setup-row__text">
                                            <p class="haus-wp-setup-row__description">
                                                <?php echo esc_html__('Inga funktioner är registrerade än.', 'webien'); ?>
                                            </p>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <?php foreach (self::$features as $slug => $feature) :
                                    $on = !in_array($slug, $off, true);
                                    ?>
                                    <div class="haus-wp-setup-row haus-wp-setup-row--center">
                                        <div class="haus-wp-setup-row__text">
                                            <strong class="haus-wp-setup-row__title"><?php echo esc_html($feature['title']); ?></strong>
                                            <p class="haus-wp-setup-row__description">
                                                <?php if ('' !== $feature['description']) : ?>
                                                    <?php echo esc_html($feature['description']); ?>
                                                <?php endif; ?>
                                                <code><?php echo esc_html($slug); ?></code>
                                            </p>
                                        </div>
                                        <div class="haus-wp-setup-row__controls">
                                            <div class="haus-wp-setup-switch">
                                                <label class="haus-wp-setup-switch__control">
                                                    <input type="checkbox"
                                                           name="on[]"
                                                           value="<?php echo esc_attr($slug); ?>"
                                                           <?php checked($on); ?>
                                                           aria-label="<?php echo esc_attr(sprintf(__('Aktivera %s', 'webien'), $feature['title'])); ?>">
                                                    <span class="haus-wp-setup-switch__track" aria-hidden="true"></span>
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="haus-wp-setup-card__foot">
                                <?php submit_button(__('Spara', 'webien'), 'primary', 'submit', false); ?>
                            </div>
                        </div>
                    </form>

                </div>
            </div>
        </div>
        <?php
    }

    public static function save(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to change site features.', 'webien'), 403);
        }
        check_admin_referer('webien_site_features');

        $on  = array_map('sanitize_key', (array) ($_POST['on'] ?? []));
        $off = array_values(array_diff(array_keys(self::$features), $on));
        update_option(self::OPTION, $off, false);

        wp_safe_redirect(self::pageUrl(['saved' => 1]));
        exit;
    }
}
