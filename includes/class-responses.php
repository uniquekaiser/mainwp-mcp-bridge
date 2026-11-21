<?php
/**
 * Stable domain response payloads used by the bridge policy workflow.
 *
 * @package MainWPMCPBridge
 */

declare( strict_types=1 );

namespace MainWP\MCP\Bridge;

final class Responses {
	/** @return array<string, mixed> */
	public static function safe_mode_blocked( string $tool, string $ability ): array {
		return array(
			'error'   => 'SAFE_MODE_BLOCKED',
			'message' => 'Safe mode blocked destructive operation: ' . $tool,
			'details' => array(
				'tool'       => $tool,
				'ability'    => $ability,
				'reason'     => 'Destructive operations are disabled in safe mode.',
				'resolution' => 'Disable safe mode on the MainWP MCP Bridge settings page only when destructive operations should be permitted.',
			),
		);
	}

	/** @return array<string, mixed> */
	public static function confirmation_unsupported( string $tool, string $ability ): array {
		return array(
			'error'   => 'CONFIRMATION_UNSUPPORTED',
			'message' => 'Destructive operation cannot be confirmed: ' . $tool,
			'details' => array(
				'tool'       => $tool,
				'ability'    => $ability,
				'reason'     => 'This destructive ability does not declare a usable confirm parameter.',
				'resolution' => 'Add a boolean confirm input upstream or mark a misclassified ability destructive:false. Tool filtering cannot make it executable; blocked tools can only remove it from discovery.',
			),
		);
	}

	/** @return array<string, mixed> */
	public static function dry_run_not_supported( string $tool, string $ability ): array {
		return array(
			'error'   => 'DRY_RUN_NOT_SUPPORTED',
			'message' => 'dry_run is not supported for this tool.',
			'details' => array(
				'tool'       => $tool,
				'ability'    => $ability,
				'reason'     => 'The ability does not declare a dry_run input, so a preview cannot be safely fabricated.',
				'resolution' => 'Remove dry_run and call with confirm:true to begin the confirmation flow.',
			),
		);
	}

	/** @return array<string, mixed> */
	public static function conflicting_parameters( string $tool, string $ability ): array {
		return array(
			'error'   => 'CONFLICTING_PARAMETERS',
			'message' => 'Cannot use user_confirmed and dry_run together.',
			'details' => array(
				'tool'       => $tool,
				'ability'    => $ability,
				'reason'     => 'dry_run previews changes; user_confirmed executes approved changes.',
				'resolution' => 'Remove one of the conflicting flags.',
			),
		);
	}

	/** @param mixed $preview @return array<string, mixed> */
	public static function confirmation_required( string $tool, string $ability, $preview, string $token, bool $has_preview ): array {
		$instructions = $has_preview
			? 'Show the preview to the user. A message that merely requests the operation is not approval: unless the user explicitly authorized proceeding through confirmation, stop and wait for an approving reply sent after they see the preview. Only with that authorization or reply, call this tool again with user_confirmed:true and this confirmation_token.'
			: 'Describe to the user exactly what this operation will do. A message that merely requests the operation is not approval: unless the user explicitly authorized proceeding through confirmation, stop and wait for an approving reply sent after they see that description. Only with that authorization or reply, call this tool again with user_confirmed:true and this confirmation_token.';

		return array(
			'status'             => 'CONFIRMATION_REQUIRED',
			'next_action'        => $has_preview ? 'show_preview_and_confirm' : 'confirm_without_preview',
			'message'            => $has_preview
				? 'Preview generated. Review the changes and obtain explicit user approval.'
				: 'No dry-run preview is available. Describe the operation and obtain explicit user approval.',
			'preview'            => $preview,
			'confirmation_token' => $token,
			'instructions'       => $instructions,
			'metadata'           => array(
				'tool'      => $tool,
				'ability'   => $ability,
				'expiresIn' => '5 minutes',
			),
		);
	}

	/** @return array<string, mixed> */
	public static function preview_required( string $tool, string $ability, string $reason ): array {
		return array(
			'error'       => 'PREVIEW_REQUIRED',
			'next_action' => 'request_preview_first',
			'message'     => 'No valid preview was found. Call with confirm:true first.',
			'details'     => array(
				'tool'       => $tool,
				'ability'    => $ability,
				'reason'     => $reason,
				'resolution' => 'Call the tool with confirm:true and without user_confirmed to obtain a new token.',
			),
		);
	}

	/** @return array<string, mixed> */
	public static function preview_expired( string $tool, string $ability ): array {
		return array(
			'error'       => 'PREVIEW_EXPIRED',
			'next_action' => 'request_new_preview',
			'message'     => 'Preview has expired. Please request a new preview.',
			'details'     => array(
				'tool'    => $tool,
				'ability' => $ability,
				'reason'  => 'Preview expired after 5 minutes.',
			),
		);
	}

	/** @return array<string, mixed> */
	public static function preview_args_mismatch( string $tool, string $ability ): array {
		return array(
			'error'       => 'PREVIEW_ARGS_MISMATCH',
			'next_action' => 'request_new_preview',
			'message'     => 'The arguments changed after the preview. Request a new preview and approval.',
			'details'     => array(
				'tool'    => $tool,
				'ability' => $ability,
			),
		);
	}

	/** @return array<string, mixed> */
	public static function no_change( string $tool, string $ability, string $code, string $reason ): array {
		return array(
			'status'  => 'NO_CHANGE',
			'message' => 'Operation had no effect: ' . $tool,
			'details' => array(
				'tool'    => $tool,
				'ability' => $ability,
				'code'    => $code,
				'reason'  => $reason,
			),
		);
	}
}
