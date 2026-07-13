<?php

namespace RRZE\BlockControl\Settings;

defined('ABSPATH') || exit;

use RRZE\BlockControl\Blocks\BlockRegistry;
use RRZE\BlockControl\Helper;

/**
 * SettingsPage
 *
 * Input & Rendering
 * Shows Tabs, full block lists, Blacklist with activated check boxes
 * saves changes via Settings.php (setOption())
 */
class SettingsPage
{
    private Settings $settings;
    private BlockRegistry $registry;

    /**
     * SettingsPage constructor.
     *
     * Stores the shared Settings and BlockRegistry instances and registers
     * the admin menu + styles hooks so the settings UI becomes available.
     */
    public function __construct(Settings $settings, BlockRegistry $registry)
    {
        $this->settings = $settings;
        $this->registry = $registry;
        add_action('admin_menu', [$this, 'registerSettingsPage']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAdminStyles']);
        add_action('admin_init', [$this, 'handleFormSubmit']);
    }

    /**
     * Block slugs that are excluded from parent/child cascade toggling.
     * These blocks can be toggled independently regardless of their parent state.
     *
     * @return string[]
     */
    private function getIndependentBlockSlugs(): array
    {
        return [
            'rrze-elements/accordions',
        ];
    }


    /**
     * Enqueue admin CSS for the settings page.
     *
     * This method loads the admin stylesheet only in the WordPress backend.
     * It should NOT be used for frontend styles.
     *
     * @param string $hook Current admin page hook suffix.
     * @return void
     */
    public function enqueueAdminStyles($hook): void
    {
        if ($hook !== 'settings_page_rrze-block-control') {
            return;
        }

        $cssPath = dirname(__DIR__, 2) . '/assets/css/admin.css';
        $jsPath  = dirname(__DIR__, 2) . '/assets/js/admin.js';

        wp_enqueue_style(
            'rrze-block-control-admin',
            plugins_url('assets/css/admin.css', dirname(__DIR__, 2) . '/rrze-block-control.php'),
            [],
            file_exists($cssPath) ? filemtime($cssPath) : '1.0.0'
        );

        wp_enqueue_script(
            'rrze-block-control-admin-js',
            plugins_url('assets/js/admin.js', dirname(__DIR__, 2) . '/rrze-block-control.php'),
            [],
            file_exists($jsPath) ? filemtime($jsPath) : '1.0.0', true
        );

        wp_localize_script('rrze-block-control-admin-js',
            'rrze_block_control', [
                'independentBlocks' => $this->getIndependentBlockSlugs(),
            ]);
    }


    /**
     *Adds a sub menu settings page to Options
     *
     * @return void
     */
    public function registerSettingsPage(): void
    {
        add_submenu_page(
            'options-general.php',
            'RRZE Block Control',
            'RRZE Block Control',
            'manage_options',
            'rrze-block-control',
            [$this, 'renderSettingsPage']
        );
    }


    /**
     * Renders the Block Control settings page.
     *
     * Acts as the central controller for the settings view:
     * - determines the selected role
     * - processes form submissions
     * - loads required data
     * - delegates rendering to specialized methods
     *
     * @return void
     */

    public function renderSettingsPage(): void
    {
        $selectedRole = $this->getSelectedRole();
        $blocksByCategory = $this->getRegisteredBlocksByCategory();
        $restrictedBlockSlugs = $this->getRestrictedBlockSlugsForRole($selectedRole);

        echo '<div class="wrap">';
        echo '<h1>' . esc_html(__('RRZE Block Control', 'rrze-block-control')) . '</h1>';
        if (isset($_GET['bc_saved']) && $_GET['bc_saved'] === '1') {
            echo '<div class="notice notice-success is-dismissible"><p>';
            echo esc_html__('Settings saved.', 'rrze-block-control');
            echo '</p></div>';
        }
        echo '<p>' . esc_html(__('Select which blocks should be available for user roles in the block editor.', 'rrze-block-control')) . '</p>';
        echo '<p>' . esc_html(__('Administrators are always allowed to use all blocks.', 'rrze-block-control')) . '</p>';

        //GET Form for role switch
        echo '<form method="get">';
        echo '<input type="hidden" name="page" value="rrze-block-control">';

        $this->renderRoleSelector($selectedRole);

        echo '</form>';

        //Saving Settings
        echo '<form method="post">';
        // Security nonce
        wp_nonce_field('rrze_block_control_save', 'rrze_block_control_nonce');

        $this->renderBlockSlugList($blocksByCategory, $restrictedBlockSlugs);

        // Submit button
        echo '<hr>';
        echo '<p class="bc-submit">';
        echo '<input type="submit" name="rrze_block_control_submit" class="button button-primary" value="' . esc_attr__('Save settings', 'rrze-block-control') . '">';
        echo '</p>';

        //Reset Button
        echo '<div class="bc-role-reset">';
        echo '<button type="submit" name="rrze_block_control_reset_role" class="bc-reset-link">';
        echo esc_html__('Reset user role to all visible', 'rrze-block-control');
        echo '</button>';
        echo '</div>';

        echo '</form>';
        echo '</div>';

    }

    /**
     * Returns the user role currently selected on the Block Control settings page.
     *
     * The settings page is only accessible to administrators and always operates
     * on a single role context at a time. If a valid role has been submitted via
     * the settings form, it is returned. Otherwise, the default role "author" is used.
     *
     * @return string WordPress role slug used as the current settings context.
     */
    private function getSelectedRole(): string
    {
        $roles = get_editable_roles();
        unset($roles['administrator']);

        $availableRoles = array_keys($roles);

        if (isset ($_GET['role'])) {
            $selectedRole = sanitize_text_field(wp_unslash($_GET['role']));
            if (in_array($selectedRole, $availableRoles, true)) {
                return $selectedRole;
            }
        }
        //default
        $defaultRole = reset($availableRoles);
        return is_string($defaultRole) ? $defaultRole : 'subscriber';

    }

    /**
     * Handles the submission of the Block Control settings form.
     *
     * Hooked into admin_init so the redirect runs before any HTML output.
     * Processes save and reset actions for the selected role.
     *
     * @return void
     */
    public function handleFormSubmit(): void
    {
        if (!isset($_GET['page']) || $_GET['page'] !== 'rrze-block-control') {
            return;
        }

        $isSave = isset($_POST['rrze_block_control_submit']);
        $isReset = isset($_POST['rrze_block_control_reset_role']);

        if (!$isSave && !$isReset) {
            return;
        }

        if (!current_user_can('manage_options')) {
            return;
        }

        //Nonce check
        if (!isset($_POST['rrze_block_control_nonce']) ||
            !wp_verify_nonce(wp_unslash($_POST['rrze_block_control_nonce']), 'rrze_block_control_save')
        ) {
            return;

        }

        $selectedRole = $this->getSelectedRole();

        if ($isReset) {
            $this->settings->resetRole($selectedRole);
            wp_safe_redirect(add_query_arg([
                'page'    => 'rrze-block-control',
                'role'    => $selectedRole,
                'bc_saved' => '1',
            ], admin_url('options-general.php')));
            exit;
        }

        $rawBlocks = $_POST['blocks'] ?? [];
        if (!is_array($rawBlocks)) {
            $rawBlocks = [];
        }

        $allSlugs = $this->registry->getAllBlockSlugs();
        $allowed = array_flip($allSlugs);

        $sanitizedBlockSlugs = [];
        foreach ($rawBlocks as $slug) {
            $slug = sanitize_text_field(wp_unslash($slug));
            if (isset($allowed[$slug])) {
                $sanitizedBlockSlugs[] = $slug;
            }
        }

        $restrictedBlockSlugs = array_values(array_diff($allSlugs, $sanitizedBlockSlugs));

        $this->settings->saveRestrictedBlockSlugsForRole($selectedRole, $restrictedBlockSlugs);

        wp_safe_redirect(add_query_arg([
            'page'    => 'rrze-block-control',
            'role'    => $selectedRole,
            'bc_saved' => '1',
        ], admin_url('options-general.php')));
        exit;

    }


    /**
     * Returns all registered blocks grouped by category.
     *
     * This method retrieves the current block list from the BlockRegistry
     * and exposes it to the settings page for rendering purposes.
     *
     * @return array Blocks grouped by category, including slug and title.
     */
    private function getRegisteredBlocksByCategory(): array
    {
        return $this->registry->getBlockSlugsByCategory();

    }


    /**
     * Returns all restricted block slugs for the given role.
     *
     * This method acts as a thin wrapper around the Settings class and is used
     * by the settings page to retrieve the currently stored block blacklist
     * for a specific user role.
     *
     * @param string $role Role identifier (e.g. "author", "editor").
     * @return array List of restricted block slugs for the role.
     */
    private function getRestrictedBlockSlugsForRole(string $role): array
    {
        return $this->settings->getBlockSlugsForRole($role);
    }


    /**
     * Renders the role selection dropdown.
     *
     * @param string $selectedRole Currently selected role.
     * @return void
     */
    private function renderRoleSelector(string $selectedRole): void
    {
        $roles = get_editable_roles();

        unset($roles['administrator']);

        echo '<div class="bc-user-role">';
        echo '<h2>' . esc_html(__('User role', 'rrze-block-control')) . '</h2>';

        echo '<p>';
        echo '<label for="rrze-block-control-role">';
        echo esc_html(__('Select the user role you want to configure:', 'rrze-block-control'));
        echo '</label>';
        echo '</p>';
        echo '</div>';


        echo '<div class="bc-role-selector">';
        echo '<select name="role" id="rrze-block-control-role" onchange="this.form.submit()">';
        foreach ($roles as $roleSlug => $roleData) {
            echo '<option value="' . esc_attr($roleSlug) . '" ' . selected($roleSlug, $selectedRole, false) . '>';
            echo esc_html(translate_user_role($roleData['name'])); //shows correct language in select field
            echo '</option>';
        }
        echo '</select>';
        echo '</div>';

    }


    /**
     * Renders the list of registered blocks grouped by category.
     *
     * This method builds a parent-child tree structure before rendering.
     * Parent blocks are rendered first, followed by their child blocks.
     *
     * Child relationships are exposed via data attributes so JavaScript
     * can later handle automatic selection behavior.
     *
     *  Checkbox is checked when block is allowed.
     *  In blacklist mode: restricted blocks are UNchecked.
     *
     * @param array $blocksByCategory Blocks grouped by category.
     * @param array $restrictedBlockSlugs Restricted block slugs for the selected role.
     * @return void
     */
    private function renderBlockSlugList(array $blocksByCategory, array $restrictedBlockSlugs): void
    {
        echo '<div class="bc-block-slug-list">';
        echo '<h2>' . esc_html(__('Available blocks', 'rrze-block-control')) . '</h2>';
        echo '<p>' . esc_html(__('Only selected blocks are available in the block editor.', 'rrze-block-control')) . '</p>';
        echo '</div>';

        foreach ($blocksByCategory as $category => $blocks) {

            $label = Helper::getCategoryLabel($category);

            echo '<fieldset class="bc-block-category">';
            echo '<legend><strong>' . esc_html($label) .
                '</strong></legend>';
            echo '<div class="bc-block-grid">';

            $childrenMap = $this->buildChildrenMap($blocks);
            $rootBlocks = [];
            $childBlocks = [];

            $slugsInCategory = array_column($blocks, 'slug');

            foreach ($blocks as $block) {
                if (!empty($block['parent'])) {
                    $parentInCategory = false;
                    foreach ($block['parent'] as $parentSlug) {
                        if (in_array($parentSlug, $slugsInCategory,
                            true)) {
                            $parentInCategory = true;
                            break;
                        }
                    }
                    if ($parentInCategory) {
                        foreach ($block['parent'] as $parentSlug) {
                            $childBlocks[$parentSlug][] = $block;
                        }
                    } else {
                        // Parent is in a different category — treat as root
                        $rootBlocks[] = $block;
                    }
                } else {
                    $rootBlocks[] = $block;
                }
            }


            $rootBlocksWithChildren = [];
            $rootBlocksWithoutChildren = [];

            foreach ($rootBlocks as $block) {
                if (!empty($childBlocks[$block['slug']])) {
                    $rootBlocksWithChildren[] = $block;
                } else {
                    $rootBlocksWithoutChildren[] = $block;
                }
            }

            // Standalone root blocks in grid
            foreach ($rootBlocksWithoutChildren as $block) {
                $this->renderBlockItem($block, $restrictedBlockSlugs,
                    $childrenMap);
            }

            echo '</div>'; // close .bc-block-grid

            // Parent-child groups below grid
            if (!empty($rootBlocksWithChildren)) {
                echo '<div class="bc-block-parent-groups">';
                foreach ($rootBlocksWithChildren as $block) {
                    echo '<div class="bc-block-group">';
                    $this->renderBlockItemRecursive($block,
                        $restrictedBlockSlugs, $childrenMap, $childBlocks);
                    echo '</div>';
                }
                echo '</div>';
            }

            // Select toggle
            echo '<div class="bc-category-actions">';
            echo '<button type="button" class="bc-select-all-category bc-toggle">';
            echo '<span class="bc-toggle-knob" aria-hidden="true"></span>';
            echo '</button>';
            echo '<span class="bc-toggle-label">' . esc_html__('Hide all blocks', 'rrze-block-control') . '</span>';
            echo '</div>';

            echo '</fieldset>';

        }
    }


    /**
     * Builds a map of parent block slugs to their child block slugs.
     *
     * @param array $blocks List of blocks in the current category.
     * @return array Map of parentSlug => [childSlug, childSlug]
     */
    private function buildChildrenMap(array $blocks): array
    {
        $map = [];

        foreach ($blocks as $block) {
            foreach ($block['parent'] ?? [] as $parentSlug) {
                $map[$parentSlug][] = $block['slug'];
            }
        }

        return $map;
    }


    /**
     * Renders a block item and recursively renders its children.
     *
     * @param array $block
     * @param array $restrictedBlockSlugs
     * @param array $childrenMap
     * @param array $childBlocks
     * @return void
     */
    private function renderBlockItemRecursive(array $block, array $restrictedBlockSlugs, array $childrenMap, array $childBlocks, array &$visited = []):
    void
    {
        $slug = $block['slug'];

        if (isset($visited[$slug])) {
            return;
        }
        $visited[$slug] = true;

        $this->renderBlockItem($block, $restrictedBlockSlugs, $childrenMap);

        if (!empty($childBlocks[$block['slug']])) {
            echo '<div class="bc-block-children">';
            foreach ($childBlocks[$block['slug']] as $child) {
                $this->renderBlockItemRecursive($child,
                    $restrictedBlockSlugs, $childrenMap, $childBlocks, $visited);
            }
            echo '</div>';
        }
    }


    /**
     * Renders a single block item as a labeled checkbox.
     *
     * @param array $block Block data (slug, title,parent, description).
     * @param array $restrictedBlockSlugs Slugs restricted for the current role.
     * @param array $childrenMap Map of parent slug to child slugs.
     * @return void
     */
    private function renderBlockItem(array $block, array $restrictedBlockSlugs, array $childrenMap): void
    {
        $slug = $block['slug'];
        if (defined('WP_DEBUG') && WP_DEBUG) {
            echo '<!-- ' . esc_html($slug) . ' | parents: ' .
                esc_html(json_encode($block['parent'])) . ' -->';
        }

        $title = $block['title'] ?? '';

        if ($title === '') {
            return;
        }

        $restrictedMap = array_flip($restrictedBlockSlugs);
        $isRestricted = isset($restrictedMap[$slug]);
        $isChecked = !$isRestricted;
        $classes = 'bc-block-item' . ($isChecked ? ' is-checked' :
                '');

        $data = ' data-block="' . esc_attr($slug) . '"';

        if (!empty($childrenMap[$slug])) {
            $data .= ' data-children="' . esc_attr(implode(',',
                    $childrenMap[$slug])) . '"';
        }

        if (!empty($block['parent'])) {
            $data .= ' data-parents="' . esc_attr(implode(',',
                    $block['parent'])) . '"';
            $classes .= ' bc-block-item-child';
        }

        $description = $block['description'] ?? '';

        echo '<label class="' . esc_attr($classes) . '"' . $data . '>';
        echo '<input type="checkbox" name="blocks[]" value="' .
            esc_attr($slug) . '" ' . checked($isChecked, true, false) . '>';
        echo ' <span class="bc-block-title">' . esc_html($title) . '</span>';

        if ($description !== '') {
            echo '<span class="bc-block-info" tabindex="0">';
            echo '<span class="dashicons dashicons-info-outline bc-block-info-trigger" aria-hidden="true"></span>';
            echo '<span class="bc-block-tooltip" role="tooltip">';
            echo '<span class="bc-block-tooltip-text">' .
                esc_html($description) . '</span>';
            echo '</span>';
            echo '</span>';
        }

        echo '</label>';
    }
}




