<?php
/**
 * The free "Needs your attention" checks (spec 9.7).
 *
 * @package EMCP_Tools
 * @since   3.18.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared item builder.
 */
abstract class EMCP_Tools_Attention_Base implements EMCP_Tools_Attention_Check {

	/**
	 * @param string $page Admin page suffix after `emcp-tools`, e.g. '-tools'.
	 */
	protected static function url( string $page ): string {
		return admin_url( 'admin.php?page=' . EMCP_Tools_Admin::PAGE_SLUG . $page );
	}

	/**
	 * @param string $severity info, warning or danger.
	 * @param string $icon     Icon name.
	 * @param string $title    Title.
	 * @param string $body     Body.
	 * @param string $label    Action label.
	 * @param string $url      Action URL.
	 */
	protected function make( string $severity, string $icon, string $title, string $body, string $label, string $url ): array {
		return array(
			'id'           => $this->id(),
			'icon'         => $icon,
			'title'        => $title,
			'body'         => $body,
			'action_label' => $label,
			'action_url'   => $url,
			'severity'     => $severity,
		);
	}
}

/** The MCP server is switched off. */
final class EMCP_Tools_Attention_Server_Off extends EMCP_Tools_Attention_Base {
	public function id(): string {
		return 'mcp-server-off';
	}
	public function applies(): bool {
		return ! get_option( 'emcp_tools_server_enabled', true );
	}
	public function state(): string {
		return 'off';
	}
	public function item(): array {
		return $this->make( 'danger', 'server', __( 'The MCP server is off', 'emcp-tools' ), __( 'AI clients can\'t connect until you turn it back on.', 'emcp-tools' ), __( 'Open Connection', 'emcp-tools' ), self::url( '-connection' ) );
	}
}

/** Changes that could not be recorded, an old-code client, a stuck cutover. */
final class EMCP_Tools_Attention_History extends EMCP_Tools_Attention_Base {
	private function notices(): array {
		return class_exists( 'EMCP_Tools_Change_Notices' ) ? EMCP_Tools_Change_Notices::state() : array();
	}
	public function id(): string {
		return 'history-not-recorded';
	}
	public function applies(): bool {
		$n = $this->notices();
		return (int) ( $n['unrecorded'] ?? 0 ) > 0 || ! empty( $n['stray'] ) || '' !== (string) ( $n['cutover_error'] ?? '' );
	}
	public function state(): string {
		$n = $this->notices();
		return (int) ( $n['unrecorded'] ?? 0 ) . '|' . ( empty( $n['stray'] ) ? '0' : '1' ) . '|' . (string) ( $n['cutover_error'] ?? '' );
	}
	public function item(): array {
		return $this->make( 'warning', 'history', __( 'Some AI changes weren\'t recorded', 'emcp-tools' ), __( 'History can\'t undo them. Open History for details.', 'emcp-tools' ), __( 'Open History', 'emcp-tools' ), self::url( '-history' ) );
	}
}

/** Sandbox drafts whose review flagged something. */
final class EMCP_Tools_Attention_Sandbox extends EMCP_Tools_Attention_Base {
	private function count(): int {
		return class_exists( 'EMCP_Tools_Admin_Sandbox_Data' ) ? EMCP_Tools_Admin_Sandbox_Data::flagged_count() : 0;
	}
	public function id(): string {
		return 'sandbox-review';
	}
	public function applies(): bool {
		return $this->count() > 0;
	}
	public function state(): string {
		return (string) $this->count();
	}
	public function item(): array {
		$n = $this->count();
		/* translators: %d: number of sandbox items. */
		return $this->make( 'warning', 'code', sprintf( _n( '%d sandbox item awaiting review', '%d sandbox items awaiting review', $n, 'emcp-tools' ), $n ), __( 'AI-authored code stays inactive until you approve it.', 'emcp-tools' ), __( 'Review drafts', 'emcp-tools' ), self::url( '-widgets' ) );
	}
}

/**
 * Tools switched off on the Tools screen, counted like the Dashboard health
 * strip (visible tools minus enabled ones): the disabled option also lists
 * tools of other builders and inactive packs.
 */
final class EMCP_Tools_Attention_Tools extends EMCP_Tools_Attention_Base {
	/** @var callable|null */
	private $counter;

	/**
	 * @param callable|null $counter Returns the disabled count (tests).
	 */
	public function __construct( ?callable $counter = null ) {
		$this->counter = $counter;
	}

	private function count(): int {
		if ( $this->counter ) {
			return (int) call_user_func( $this->counter );
		}
		if ( ! class_exists( 'EMCP_Tools_Admin' ) && class_exists( 'EMCP_Tools_Bootstrap' ) ) {
			EMCP_Tools_Bootstrap::require_admin_classes();
		}
		if ( class_exists( 'EMCP_Tools_Admin' ) ) {
			$admin = new EMCP_Tools_Admin();
			return max( 0, $admin->get_total_tool_count() - $admin->get_enabled_tool_count() );
		}
		return count( (array) get_option( 'emcp_tools_disabled_tools', array() ) );
	}
	public function id(): string {
		return 'tools-disabled';
	}
	public function applies(): bool {
		return $this->count() > 0;
	}
	public function state(): string {
		return (string) $this->count();
	}
	public function item(): array {
		$n = $this->count();
		/* translators: %d: number of disabled tools. */
		return $this->make( 'info', 'wrench', sprintf( _n( '%d tool is disabled', '%d tools are disabled', $n, 'emcp-tools' ), $n ), __( 'Your AI can\'t call them.', 'emcp-tools' ), __( 'Review tools', 'emcp-tools' ), self::url( '-tools&status=disabled' ) );
	}
}

/** Abilities the MCP Adapter refused to turn into tools (issue #227). */
final class EMCP_Tools_Attention_Tool_Registration extends EMCP_Tools_Attention_Base {

	/** @var array|null Stored result, for tests. */
	private $stored;

	public function __construct( ?array $stored = null ) {
		$this->stored = $stored;
	}

	private function stored(): array {
		if ( null !== $this->stored ) {
			return $this->stored;
		}
		if ( ! class_exists( 'EMCP_Tools_MCP_Registration_Monitor' ) ) {
			require_once EMCP_TOOLS_DIR . 'includes/class-mcp-registration-monitor.php';
		}
		return EMCP_Tools_MCP_Registration_Monitor::stored();
	}
	public function id(): string {
		return 'tool-registration';
	}
	public function applies(): bool {
		return array() !== $this->stored();
	}
	public function state(): string {
		$s = $this->stored();
		return ( $s['count'] ?? 0 ) . ( empty( $s['emptied'] ) ? '' : ':emptied' );
	}
	public function item(): array {
		$s = $this->stored();
		if ( empty( $s['count'] ) ) {
			return $this->make( 'warning', 'wrench', __( 'Your AI app received an empty tool list', 'emcp-tools' ), __( 'EMCP offered its tools, but another plugin or custom code removed all of them from the list. Switch off other plugins one by one and reconnect to find it.', 'emcp-tools' ), __( 'Open the MCP Log', 'emcp-tools' ), self::url( '-mcp-log' ) );
		}
		$n = (int) $s['count'];
		/* translators: %d: number of tools. */
		$title = sprintf( _n( '%d tool may be missing in your AI app', '%d tools may be missing in your AI app', $n, 'emcp-tools' ), $n );
		/* translators: 1: tool names, 2: reason. */
		$body = sprintf( __( 'The MCP Adapter could not use: %1$s. Another plugin may be changing tool definitions. First reason: %2$s', 'emcp-tools' ), implode( ', ', array_slice( array_keys( $s['items'] ), 0, 3 ) ), (string) reset( $s['items'] ) );
		return $this->make( 'warning', 'wrench', $title, $body, __( 'Review tools', 'emcp-tools' ), self::url( '-tools' ) );
	}
}

/** Plugin and theme updates from core's update transients. */
final class EMCP_Tools_Attention_Updates extends EMCP_Tools_Attention_Base {
	/** @return int[] { plugins, themes } */
	private function counts(): array {
		$p = get_site_transient( 'update_plugins' );
		$t = get_site_transient( 'update_themes' );
		return array(
			is_object( $p ) && ! empty( $p->response ) ? count( (array) $p->response ) : 0,
			is_object( $t ) && ! empty( $t->response ) ? count( (array) $t->response ) : 0,
		);
	}
	public function id(): string {
		return 'updates';
	}
	public function applies(): bool {
		return array_sum( $this->counts() ) > 0;
	}
	public function state(): string {
		return implode( ':', $this->counts() );
	}
	public function item(): array {
		$n = array_sum( $this->counts() );
		/* translators: %d: number of updates. */
		return $this->make( 'info', 'refresh-cw', sprintf( _n( '%d update available', '%d updates available', $n, 'emcp-tools' ), $n ), __( 'Plugins and themes with a newer version.', 'emcp-tools' ), __( 'Open Updates', 'emcp-tools' ), self_admin_url( 'update-core.php' ) );
	}
}

/** EMCP Cloud disconnected while Marketplace installs depend on it. */
final class EMCP_Tools_Attention_Cloud extends EMCP_Tools_Attention_Base {
	public function id(): string {
		return 'cloud-disconnected';
	}
	public function applies(): bool {
		if ( ! class_exists( 'EMCP_Tools_Cloud' ) || EMCP_Tools_Cloud::is_connected() ) {
			return false;
		}
		return class_exists( 'EMCP_Tools_Marketplace_Installs' ) && array() !== EMCP_Tools_Marketplace_Installs::all();
	}
	public function state(): string {
		return 'off';
	}
	public function item(): array {
		return $this->make( 'warning', 'cloud', __( 'EMCP Cloud is disconnected', 'emcp-tools' ), __( 'Your Marketplace items can\'t get updates until you reconnect.', 'emcp-tools' ), __( 'Reconnect', 'emcp-tools' ), self::url( '-connection&section=cloud' ) );
	}
}

/**
 * The web server serves the folder where the filesystem tools keep their
 * copies (GHSA-c2mj-7378-vwp3). EMCP_Tools_FS_Backup_Store::web_check()
 * fetches a test file there weekly while copies are kept.
 */
final class EMCP_Tools_Attention_FS_Backups_Exposed extends EMCP_Tools_Attention_Base {
	private static function check(): array {
		if ( ! class_exists( 'EMCP_Tools_FS_Backup_Store' ) ) {
			return array();
		}
		$check = get_option( EMCP_Tools_FS_Backup_Store::CHECK_OPTION, array() );
		return is_array( $check ) ? $check : array();
	}
	public function id(): string {
		return 'fs-backups-exposed';
	}
	public function applies(): bool {
		return 'exposed' === ( self::check()['state'] ?? '' );
	}
	public function state(): string {
		return 'exposed|' . md5( (string) ( self::check()['dir'] ?? '' ) );
	}
	public function item(): array {
		$rule = EMCP_Tools_FS_Backup_Store::nginx_rule();
		$body = '' === $rule
			? __( 'Your web server serves the folder where Write File, Edit File and Delete File keep copies of the files they change. Block it in your server configuration, or delete the copies under History, File backups.', 'emcp-tools' )
			/* translators: %s: an nginx location rule. */
			: sprintf( __( 'Your web server serves the folder where Write File, Edit File and Delete File keep copies of the files they change. Block it with this nginx rule: %s, or delete the copies under History, File backups.', 'emcp-tools' ), $rule );
		return $this->make( 'danger', 'history', __( 'File backups can be downloaded from the web', 'emcp-tools' ), $body, __( 'Open file backups', 'emcp-tools' ), self::url( '-history' ) . '&files=1' );
	}
}

/**
 * The web server serves an EMCP folder that only Apache and IIS deny files
 * close: the content mirror or the JetReviews copies (GHSA-c2mj-7378-vwp3
 * follow-up). EMCP_Tools_Folder_Web_Check::run() checks them weekly.
 */
final class EMCP_Tools_Attention_Folders_Exposed extends EMCP_Tools_Attention_Base {
	private static function exposed(): array {
		return class_exists( 'EMCP_Tools_Folder_Web_Check' ) ? EMCP_Tools_Folder_Web_Check::exposed() : array();
	}
	public function id(): string {
		return 'folders-exposed';
	}
	public function applies(): bool {
		return ! empty( self::exposed() );
	}
	public function state(): string {
		$parts = array();
		foreach ( self::exposed() as $id => $r ) {
			$parts[] = $id . ':' . ( $r['dir'] ?? '' );
		}
		sort( $parts );
		return 'exposed|' . md5( implode( '|', $parts ) );
	}
	public function item(): array {
		$lines = array();
		foreach ( self::exposed() as $r ) {
			$url     = (string) ( $r['url'] ?? '' );
			$rule    = EMCP_Tools_Folder_Web_Check::nginx_rule( $url );
			$lines[] = '' === $rule
				? (string) ( $r['label'] ?? '' )
				/* translators: 1: folder description, 2: an nginx location rule, 3: a Caddy directive. */
				: sprintf( __( '%1$s (nginx: %2$s; Caddy, before file_server: %3$s)', 'emcp-tools' ), (string) ( $r['label'] ?? '' ), $rule, EMCP_Tools_Folder_Web_Check::caddy_rule( $url ) );
		}
		/* translators: %s: the folders and the rules that close them. */
		$body = sprintf( __( 'Your web server serves folders EMCP keeps private, and ignores the .htaccess and web.config files inside them. Block them in your server configuration: %s.', 'emcp-tools' ), implode( '; ', $lines ) );
		return $this->make( 'danger', 'lock', __( 'Private EMCP folders can be downloaded from the web', 'emcp-tools' ), $body, __( 'Open Tools', 'emcp-tools' ), self::url( '-tools' ) );
	}
}

/**
 * No MCP Adapter loads, the official plugin is too old, or EMCP runs on another
 * plugin's bundled copy. EMCP's own copy serving is not an item: it is a
 * permanent fallback. Same states and wording as the banner of
 * EMCP_Tools_Adapter_Installer, with the same one-click action.
 */
final class EMCP_Tools_Adapter_Attention extends EMCP_Tools_Attention_Base {

	/** @var array|null EMCP_Tools_Adapter_Bootstrap::status() for tests. */
	private $status;

	/** @var bool|null Whether any adapter copy is loaded, for tests. */
	private $loaded;

	public function __construct( ?array $status = null, ?bool $loaded = null ) {
		$this->status = $status;
		$this->loaded = $loaded;
	}

	private function status(): array {
		if ( null === $this->status ) {
			$this->status = EMCP_Tools_Adapter_Bootstrap::status();
		}
		return $this->status;
	}

	private function banner(): ?array {
		if ( ! class_exists( 'EMCP_Tools_Adapter_Installer' ) ) {
			require_once EMCP_TOOLS_DIR . 'includes/class-adapter-installer.php';
		}
		$loaded = null === $this->loaded ? EMCP_Tools_Adapter_Bootstrap::is_loaded() : $this->loaded;
		return EMCP_Tools_Adapter_Installer::banner( $this->status(), $loaded );
	}

	public function id(): string {
		return 'mcp-adapter';
	}

	public function applies(): bool {
		return null !== $this->banner();
	}

	public function state(): string {
		$s = $this->status();
		return (string) $s['state'] . '@' . (string) $s['version'] . '@' . (string) ( $s['plugin'] ?? '' );
	}

	public function item(): array {
		$b        = (array) $this->banner();
		$url      = EMCP_Tools_Adapter_Installer::can( (string) $this->status()['state'] ) ? EMCP_Tools_Adapter_Installer::action_url() : self_admin_url( 'plugin-install.php?s=mcp-adapter&tab=search&type=term' );
		$type     = (string) ( $b['type'] ?? 'info' );
		$severity = array(
			'error'   => 'danger',
			'warning' => 'warning',
		)[ $type ] ?? 'info';
		$title    = 'error' === $type ? __( 'MCP Adapter is needed', 'emcp-tools' ) : __( 'Install the official MCP Adapter', 'emcp-tools' );
		return $this->make( $severity, 'plug', $title, (string) ( $b['message'] ?? '' ), (string) ( $b['button'] ?? '' ), $url );
	}
}
