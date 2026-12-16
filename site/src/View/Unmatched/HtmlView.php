<?php

/**
 * @license GNU General Public License version 2 or later
 */

namespace ZabbixPortal\Component\Zabbix\Site\View\Unmatched;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use ZabbixPortal\Component\Zabbix\Administrator\Support\ComponentAccess;

/**
 * Shown instead of a portal page when the user is not linked to a Zabbix user (default layout)
 * or Zabbix cannot be reached (unavailable layout).
 */
final class HtmlView extends BaseHtmlView
{
    use ComponentAccess;

    public string $status = 'none';

    public string $kind = '';

    /** Dark mode set in Integration Settings ('' = as the template). */
    public string $themeAttributes = '';

    public function display($tpl = null): void
    {
        $input        = Factory::getApplication()->getInput();
        $this->status = $input->getCmd('status', 'none');
        $this->kind   = $input->getCmd('kind', '');

        try {
            $this->themeAttributes = $this->zabbix()->getSettingsRepository()->load()->themeAttributes();
        } catch (\Throwable) {
            // The settings cannot be read: the page follows the template.
        }

        $document = $this->getDocument();
        $document->setTitle(Text::_('COM_ZABBIX_UNMATCHED_TITLE'));
        $document->setMetaData('robots', 'noindex, nofollow');
        $document->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_zabbix');
        // portal.js: light or dark as the page around it (portal.css, dark mode).
        $document->getWebAssetManager()->useStyle('com_zabbix.portal')->useScript('com_zabbix.portal');

        parent::display($tpl);
    }
}
