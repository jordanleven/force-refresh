<?php
/**
 * Our WP-CLI commands, for requesting refreshes from deploy scripts and cron jobs.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Cli;

\WP_CLI::add_command( 'force-refresh', Cli_Command::class );
