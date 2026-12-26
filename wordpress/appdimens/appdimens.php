<?php
/**
 * Plugin Name:       AppDimens
 * Plugin URI:        https://github.com/bodenberg/appdimens-php
 * Description:       Responsive sizes for themes and blocks: write p:16sdp or calc(16 * var(--sdp)) and the size follows the screen, with CSS alone.
 * Version:           3.3.0
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * Author:            Jean Bodenberg
 * Author URI:        https://github.com/bodenberg
 * License:           Apache-2.0
 * License URI:       https://www.apache.org/licenses/LICENSE-2.0
 * Text Domain:       appdimens
 */

declare(strict_types=1);

namespace AppDimens\WordPress;

use AppDimens\AppDimensException;
use AppDimens\Css\Page;
use AppDimens\Custom\Document;
use AppDimens\Strategy;

defined('ABSPATH') || exit;

const OPTION = 'appdimens';

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'AppDimens\\') && !str_starts_with($class, __NAMESPACE__ . '\\')) {
        // lib/ is in the zip; the second folder is the library when the plugin runs from its repository.
        foreach ([__DIR__ . '/lib/', __DIR__ . '/../../src/'] as $folder) {
            $file = $folder . strtr(substr($class, 10), '\\', '/') . '.php';
            if (is_file($file)) {
                require $file;

                return;
            }
        }
    }
});

/** @return array{strategies: list<string>, custom: string} */
function options(): array
{
    $saved = get_option(OPTION);
    $saved = is_array($saved) ? $saved : [];
    $names = array_column(Strategy::cases(), 'value');

    return [
        'strategies' => array_values(array_intersect($names, is_array($saved['strategies'] ?? null) ? $saved['strategies'] : ['scaled'])),
        'custom' => is_string($saved['custom'] ?? null) ? $saved['custom'] : '',
    ];
}

/**
 * The library, set up for this site. Themes and plugins may use it too: `AppDimens\WordPress\page()->css('8sdp 16sdp')`.
 */
function page(): Page
{
    static $page = null;
    if ($page === null) {
        $options = options();
        $config = [
            /** Built-in strategies whose variables go on every page. */
            'strategies' => (array) apply_filters('appdimens_strategies', $options['strategies']),
            /** Custom strategies: JSON text, the path of a .json file, or an array. */
            'custom' => apply_filters('appdimens_custom_strategies', $options['custom']),
        ];
        $cache = static function (string $key, \Closure $make): string {
            $css = get_transient($key);
            if (!is_string($css)) {
                $css = $make();
                set_transient($key, $css, WEEK_IN_SECONDS);
            }

            return $css;
        };
        try {
            $page = Page::fromConfig($config, $cache);
        } catch (AppDimensException $e) { // from a filter: the settings page only saves what works
            _doing_it_wrong('appdimens_custom_strategies', esc_html($e->getMessage()), '3.3.0');
            $page = Page::fromConfig([], $cache);
        }
    }

    return $page;
}

// ---- Front end

add_action('wp_head', static function (): void {
    echo page()->styles(); // phpcs:ignore WordPress.Security.EscapeOutput -- generated CSS
}, 7);

// WordPress 6.9+ holds a page before it is sent, so that rules can go in the head for classes found anywhere in it.
add_filter('wp_template_enhancement_output_buffer', static fn (string $html): string => page()->inject($html, variables: false));

// ---- Block editor: the variables, and the classes that the post already has when it opens.

add_action('enqueue_block_assets', static function (): void {
    if (!is_admin()) {
        return;
    }
    $post = get_post();
    wp_register_style('appdimens', false, [], '3.3.0');
    wp_enqueue_style('appdimens');
    wp_add_inline_style('appdimens', page()->variables() . page()->rules($post instanceof \WP_Post ? $post->post_content : ''));
});

// ---- Settings > AppDimens

add_action('admin_init', static function (): void {
    register_setting('appdimens', OPTION, [
        'type' => 'object',
        'sanitize_callback' => __NAMESPACE__ . '\\sanitize',
        'default' => ['strategies' => ['scaled'], 'custom' => ''],
    ]);
});

/** @return array{strategies: list<string>, custom: string} */
function sanitize(mixed $input): array
{
    $input = is_array($input) ? $input : [];
    $strategies = is_array($input['strategies'] ?? null) ? array_filter($input['strategies'], 'is_string') : [];
    $custom = is_string($input['custom'] ?? null) ? trim($input['custom']) : '';
    if ($custom !== '') {
        try {
            Document::parse($custom);
        } catch (AppDimensException $e) {
            /* translators: %s: what is wrong in the document */
            add_settings_error(OPTION, 'custom', sprintf(__('The custom strategies were not saved: %s', 'appdimens'), esc_html($e->getMessage())));
            $custom = options()['custom'];
        }
    }

    return ['strategies' => array_values(array_intersect(array_column(Strategy::cases(), 'value'), $strategies)), 'custom' => $custom];
}

add_action('admin_menu', static function (): void {
    add_options_page(__('AppDimens', 'appdimens'), __('AppDimens', 'appdimens'), 'manage_options', 'appdimens', __NAMESPACE__ . '\\settings');
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), static function (array $links): array {
    array_unshift($links, sprintf('<a href="%s">%s</a>', esc_url(admin_url('options-general.php?page=appdimens')), esc_html__('Settings', 'appdimens')));

    return $links;
});

function settings(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }
    $options = options();
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('AppDimens', 'appdimens'); ?></h1>
        <p><?php echo wp_kses(__('In a block, open Advanced and add a class such as <code>p:16sdp</code> or <code>fs@sw600:18ssp</code>. In CSS and in theme.json, write <code>calc(16 * var(--sdp))</code>.', 'appdimens'), ['code' => []]); ?></p>
        <form action="options.php" method="post">
            <?php settings_fields('appdimens'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('Variables on every page', 'appdimens'); ?></th>
                    <td>
                        <fieldset>
                            <legend class="screen-reader-text"><?php esc_html_e('Variables on every page', 'appdimens'); ?></legend>
                            <?php foreach (Strategy::cases() as $strategy) { ?>
                                <label><input type="checkbox" name="<?php echo esc_attr(OPTION); ?>[strategies][]" value="<?php echo esc_attr($strategy->value); ?>" <?php checked(in_array($strategy->value, $options['strategies'], true)); ?>>
                                <?php echo esc_html($strategy->value); ?> <code>--<?php echo esc_html($strategy->prefix()); ?>sdp</code></label><br>
                            <?php } ?>
                        </fieldset>
                        <p class="description"><?php esc_html_e('For your own CSS. Classes bring the variables they need by themselves.', 'appdimens'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="appdimens-custom"><?php esc_html_e('Custom strategies (JSON)', 'appdimens'); ?></label></th>
                    <td>
                        <textarea id="appdimens-custom" class="large-text code" rows="10" spellcheck="false" name="<?php echo esc_attr(OPTION); ?>[custom]"><?php echo esc_textarea($options['custom']); ?></textarea>
                        <p class="description"><?php echo wp_kses(__('The same document as in every AppDimens library. A strategy named <code>brand</code> gives <code>p:16cdp-brand</code>.', 'appdimens'), ['code' => []]); ?></p>
                    </td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}
