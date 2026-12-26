<?php

/**
 * Installer script for com_zabbix.
 *
 * @license GNU General Public License version 2 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            InstallerScriptInterface::class,
            new class () implements InstallerScriptInterface {
                private const MIN_PHP    = '8.3.0';
                private const MIN_JOOMLA = '6.0.0';

                public function install(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function update(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function uninstall(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function preflight(string $type, InstallerAdapter $adapter): bool
                {
                    if ($type === 'uninstall') {
                        return true;
                    }

                    $app = Factory::getApplication();

                    if (version_compare(PHP_VERSION, self::MIN_PHP, '<')) {
                        $app->enqueueMessage(Text::sprintf('COM_ZABBIX_INSTALL_MIN_PHP', self::MIN_PHP), 'error');

                        return false;
                    }

                    if (version_compare(JVERSION, self::MIN_JOOMLA, '<')) {
                        $app->enqueueMessage(Text::sprintf('COM_ZABBIX_INSTALL_MIN_JOOMLA', self::MIN_JOOMLA), 'error');

                        return false;
                    }

                    if (!\extension_loaded('openssl') || !\in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
                        $app->enqueueMessage(Text::_('COM_ZABBIX_INSTALL_NO_OPENSSL'), 'error');

                        return false;
                    }

                    if (!\extension_loaded('curl')) {
                        $app->enqueueMessage(Text::_('COM_ZABBIX_INSTALL_NO_CURL'), 'error');

                        return false;
                    }

                    // An older package over a newer one: its code cannot read what the newer
                    // version stored (the encrypted token's format, for one), and the database
                    // changes of the newer version stay.
                    $installed = $type === 'update' ? $this->installedVersion() : '';
                    $new       = (string) ($adapter->getManifest()->version ?? '');

                    if ($installed !== '' && $new !== '' && version_compare($new, $installed, '<')) {
                        $app->enqueueMessage(Text::sprintf('COM_ZABBIX_INSTALL_DOWNGRADE', $new, $installed), 'error');

                        return false;
                    }

                    return true;
                }

                /** The version in Joomla's extensions table, or '' when it cannot be read. */
                private function installedVersion(): string
                {
                    try {
                        $db    = Factory::getContainer()->get(DatabaseInterface::class);
                        $query = $db->createQuery()
                            ->select($db->quoteName('manifest_cache'))
                            ->from($db->quoteName('#__extensions'))
                            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                            ->where($db->quoteName('element') . ' = ' . $db->quote('com_zabbix'));
                        $cache = json_decode((string) $db->setQuery($query)->loadResult(), true);

                        return \is_array($cache) && \is_string($cache['version'] ?? null) ? $cache['version'] : '';
                    } catch (\Throwable) {
                        return '';
                    }
                }

                public function postflight(string $type, InstallerAdapter $adapter): bool
                {
                    if ($type === 'install') {
                        Factory::getApplication()->enqueueMessage(Text::_('COM_ZABBIX_INSTALL_NEXT_STEPS'), 'info');
                    }

                    // Cached Zabbix answers (users, rights, dashboards) were written by the old
                    // version: the new one reads them afresh, so a changed format or rule
                    // applies at once.
                    if ($type === 'update') {
                        try {
                            $db = Factory::getContainer()->get(DatabaseInterface::class);
                            $db->setQuery($db->createQuery()->delete($db->quoteName('#__zabbix_cache')))->execute();
                        } catch (\Throwable) {
                            // The cache expires by itself (Cache (minutes) in Integration Settings).
                        }

                        $this->removeOrphanMappings();
                    }

                    return true;
                }

                /**
                 * Mappings of Joomla users deleted since (they hold the user's e-mail address), as
                 * MappingManager::removeOrphans() does, with the same audit entry.
                 */
                private function removeOrphanMappings(): void
                {
                    try {
                        $db    = Factory::getContainer()->get(DatabaseInterface::class);
                        $users = $db->createQuery()->select($db->quoteName('id'))->from($db->quoteName('#__users'));
                        $query = $db->createQuery()
                            ->select($db->quoteName('joomla_user_id'))
                            ->from($db->quoteName('#__zabbix_usermap'))
                            ->where($db->quoteName('joomla_user_id') . ' NOT IN (' . $users . ')');
                        $ids   = array_map('intval', $db->setQuery($query)->loadColumn());

                        if ($ids === []) {
                            return;
                        }

                        $db->setQuery(
                            $db->createQuery()->delete($db->quoteName('#__zabbix_usermap'))->whereIn($db->quoteName('joomla_user_id'), $ids)
                        )->execute();

                        foreach ($ids as $id) {
                            $row = (object) [
                                'user_id'  => $id,
                                'actor_id' => 0,
                                'action'   => 'mapping.remove',
                                'result'   => 'ok',
                                'detail'   => 'Joomla user deleted',
                                'created'  => gmdate('Y-m-d H:i:s'),
                            ];
                            $db->insertObject('#__zabbix_audit', $row);
                        }
                    } catch (\Throwable) {
                        // Removed later, when User Mappings is opened.
                    }
                }
            }
        );
    }
};
