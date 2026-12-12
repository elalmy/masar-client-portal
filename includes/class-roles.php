<?php
/**
 * Roles and capabilities.
 *
 * @package Masar
 */

namespace Masar;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the plugin capabilities and the team member role.
 */
final class Roles {

	const CAP_MANAGE = 'masar_manage';
	const CAP_WORK   = 'masar_work';
	const ROLE       = 'masar_team_member';

	/**
	 * Add the role and capabilities.
	 *
	 * @return void
	 */
	public static function install() {
		$role = get_role( self::ROLE );
		if ( ! $role ) {
			add_role(
				self::ROLE,
				__( 'Masar Team Member', 'masar-client-portal' ),
				array(
					'read'         => true,
					self::CAP_WORK => true,
				)
			);
		} else {
			$role->add_cap( 'read' );
			$role->add_cap( self::CAP_WORK );
		}

		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( self::CAP_MANAGE );
			$admin->add_cap( self::CAP_WORK );
		}
	}

	/**
	 * Remove the role and capabilities.
	 *
	 * @return void
	 */
	public static function uninstall() {
		remove_role( self::ROLE );
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->remove_cap( self::CAP_MANAGE );
			$admin->remove_cap( self::CAP_WORK );
		}
	}
}
