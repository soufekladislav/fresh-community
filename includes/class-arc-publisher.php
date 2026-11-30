<?php
defined('ABSPATH') || exit;

/**
 * Community publisher permission. A public community profile grants a secondary
 * WP role for identification only, not global publish_posts/editor or media privileges.
 */
final class ARC_Publisher {
    public static function boot(): void {
        if (!get_role('arc_publisher')) {
            add_role('arc_publisher', 'Community Publisher', [
                'read' => true,
                // No media library capability: uploads are handled by the dedicated form.
            ]);
        }
        $role = get_role('arc_publisher');
        if ($role && $role->has_cap('upload_files')) $role->remove_cap('upload_files');
        add_action('added_user_meta', [self::class, 'on_meta_change'], 20, 4);
        add_action('deleted_user_meta', [self::class, 'on_meta_change'], 20, 4);
        add_action('updated_user_meta', [self::class, 'on_meta_change'], 20, 4);
        add_action('wp_login', static function($login, $user): void {
            if ($user instanceof WP_User) self::sync_role((int) $user->ID);
        }, 35, 2);
    }

    public static function allowed(int $uid): bool {
        return $uid > 0
            && ARC_Config::enabled('publisher_enabled')
            && ARC_Access::member($uid)
            && ARC_Profile::visibility($uid) === 'public'
            && !get_user_meta($uid, '_arc_community_suspended', true)
            && !get_user_meta($uid, '_arc_publisher_suspended', true);
    }

    public static function on_meta_change($meta_id, $uid, $key, $value): void {
        if ($key === '_arc_profile_visibility' || $key === ARC_Access::APPROVED || in_array($key, ['_arc_community_suspended','_arc_publisher_suspended'], true)) {
            self::sync_role((int) $uid);
        }
    }

    public static function sync_role(int $uid): void {
        $user = get_userdata($uid);
        if (!$user instanceof WP_User) return;
        $has = in_array('arc_publisher', $user->roles, true);
        $should = self::allowed($uid);
        if ($should && !$has) $user->add_role('arc_publisher');
        if (!$should && $has) $user->remove_role('arc_publisher');
    }

    /** Only the configured parent blog category and its descendants. */
    public static function category_ids(): array {
        $root = absint(ARC_Config::get('publisher_category_id'));
        if (!$root || !term_exists($root, 'category')) return [];
        $children = get_term_children($root, 'category');
        return array_values(array_unique(array_merge([$root], is_wp_error($children) ? [] : array_map('absint', $children))));
    }
}
