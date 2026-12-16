<?php

/**
 * @license GNU General Public License version 2 or later
 */

namespace ZabbixPortal\Component\Zabbix\Administrator\Security;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

final class KeyVaultException extends \RuntimeException
{
    /** The value was encrypted with another master secret (Joomla's secret or ZABBIX_PORTAL_SECRET changed). */
    public const KEY_CHANGED = 1;
}
