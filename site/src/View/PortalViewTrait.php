<?php

/**
 * @license GNU General Public License version 2 or later
 */

namespace ZabbixPortal\Component\Zabbix\Site\View;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use ZabbixPortal\Component\Zabbix\Administrator\Support\Formatter;
use ZabbixPortal\Component\Zabbix\Site\Model\PortalModel;

/**
 * Shared by the portal views:
 *  - heading and browser title from the menu item (title, Page Heading, Browser Page Title,
 *    Show Page Heading), as in Joomla core;
 *  - noindex/nofollow, the portal stylesheet and scripts, and the texts the scripts use.
 */
trait PortalViewTrait
{
    public string $pageHeading = '';

    public bool $showPageHeading = true;

    public Formatter $f;

    /** Dark mode set in Integration Settings, for the portal's root element ('' = as the template). */
    public string $themeAttributes = '';

    /** Severity names (0-5), translated. */
    public static function severityName(int $severity): string
    {
        return Text::_('COM_ZABBIX_SEVERITY_' . max(0, min(5, $severity)));
    }

    protected function preparePage(PortalModel $model, string $view, string $titleKey): void
    {
        $heading = $title = Text::_($titleKey);
        $show    = true;
        $item    = Factory::getApplication()->getMenu()->getActive();

        if ($item !== null && ($item->query['option'] ?? '') === 'com_zabbix' && ($item->query['view'] ?? '') === $view) {
            $params    = $item->getParams();
            $menuTitle = trim((string) $item->title);

            if ($menuTitle !== '') {
                $heading = $title = $menuTitle;
            }

            $heading = trim((string) $params->get('page_heading', '')) ?: $heading;
            $title   = trim((string) $params->get('page_title', '')) ?: $title;
            $show    = (string) $params->get('show_page_heading', '') !== '0';
        }

        $this->pageHeading     = $heading;
        $this->showPageHeading = $show;
        $this->f               = $model->formatter();
        $this->themeAttributes = $model->settings()->themeAttributes();

        $this->setPortalTitle($title);

        $document = $this->getDocument();
        $document->setMetaData('robots', 'noindex, nofollow');
        $assets = $document->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('com_zabbix');
        $assets->useStyle('com_zabbix.portal');
        $assets->useScript('com_zabbix.portal');

        // Zabbix's severity colours (as set in Zabbix); portal.js applies them to the page.
        $document->addScriptOptions('com_zabbix.colours', ['severity' => $model->severityColours()]);

        foreach (['0', '1', '2', '3', '4', '5'] as $s) {
            Text::script('COM_ZABBIX_SEVERITY_' . $s);
        }

        foreach (
            [
            'COM_ZABBIX_SEVERITY', 'COM_ZABBIX_JS_LOADING', 'COM_ZABBIX_JS_ERROR', 'COM_ZABBIX_JS_NO_DATA', 'COM_ZABBIX_JS_NOT_DRAWN',
            'COM_ZABBIX_JS_OPEN_IN_ZABBIX', 'COM_ZABBIX_JS_TIME', 'COM_ZABBIX_JS_HOST', 'COM_ZABBIX_JS_PROBLEM',
            'COM_ZABBIX_JS_DURATION', 'COM_ZABBIX_JS_ACK', 'COM_ZABBIX_JS_YES', 'COM_ZABBIX_JS_NO', 'COM_ZABBIX_JS_VALUE',
            'COM_ZABBIX_JS_ITEM', 'COM_ZABBIX_JS_TOTAL', 'COM_ZABBIX_JS_HOSTGROUP', 'COM_ZABBIX_JS_AVAILABLE',
            'COM_ZABBIX_JS_UNAVAILABLE', 'COM_ZABBIX_JS_UNKNOWN', 'COM_ZABBIX_JS_MIXED', 'COM_ZABBIX_JS_MAINTENANCE',
            'COM_ZABBIX_JS_MORE', 'COM_ZABBIX_JS_PROBLEMS_CAPPED', 'COM_ZABBIX_JS_UPDATED', 'COM_ZABBIX_JS_ERROR_NOT_LINKED', 'COM_ZABBIX_JS_ERROR_LOGIN',
            'COM_ZABBIX_JS_NONE', 'COM_ZABBIX_JS_AGENT', 'COM_ZABBIX_JS_SNMP', 'COM_ZABBIX_JS_IPMI', 'COM_ZABBIX_JS_JMX',
            'COM_ZABBIX_JS_AGENT_ACTIVE', 'COM_ZABBIX_JS_TAGS', 'COM_ZABBIX_JS_CLOSE', 'COM_ZABBIX_JS_SHOW_LIST', 'COM_ZABBIX_JS_SHOWING_FIRST', 'COM_ZABBIX_JS_SI_PARAMETER', 'COM_ZABBIX_JS_SI_VERSION',
            'COM_ZABBIX_JS_SI_HOSTS', 'COM_ZABBIX_JS_SI_TEMPLATES', 'COM_ZABBIX_JS_SI_ITEMS', 'COM_ZABBIX_JS_SI_TRIGGERS', 'COM_ZABBIX_JS_SI_USERS',
            ] as $key
        ) {
            Text::script($key);
        }
    }

    /**
     * The browser title, with the site name before or after it as the Global Configuration asks.
     */
    public function setPortalTitle(string $title): void
    {
        $app  = Factory::getApplication();
        $site = trim((string) $app->get('sitename', ''));

        $title = match ($site === '' ? 0 : (int) $app->get('sitename_pagetitles', 0)) {
            1       => $site . ' - ' . $title,
            2       => $title . ' - ' . $site,
            default => $title,
        };

        $this->getDocument()->setTitle($title);
    }

    /**
     * Hidden fields for a GET filter form. Without SEF URLs, the browser replaces the query of the
     * form's action with the form's fields, so option, view and Itemid must be fields too.
     */
    public function formHidden(string $view): string
    {
        $app = Factory::getApplication();

        if ((int) $app->get('sef', 1) === 1) {
            return '';
        }

        $html = '<input type="hidden" name="option" value="com_zabbix">'
            . '<input type="hidden" name="view" value="' . htmlspecialchars($view, ENT_QUOTES, 'UTF-8') . '">';
        $item = $app->getMenu()->getActive();

        if ($item !== null) {
            $html .= '<input type="hidden" name="Itemid" value="' . (int) $item->id . '">';
        }

        return $html;
    }

    /**
     * A small icon as inline SVG in the text colour. The component draws its own icons: Joomla's
     * icon font (icon-out-2) is not loaded by every template (e.g. Helix Ultimate),
     * and an empty icon pushed the button text off centre.
     */
    public function icon(string $name): string
    {
        $paths = [
            'external' => '<path d="M14 4h6v6"/><path d="M20 4l-9 9"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
        ];

        return '<svg class="zbx-icon zbx-icon--' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '" viewBox="0 0 24 24" width="16" height="16"'
            . ' fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"'
            . ' aria-hidden="true" focusable="false">' . ($paths[$name] ?? '') . '</svg>';
    }

    public function url(string $query): string
    {
        return Route::_('index.php?option=com_zabbix&' . $query);
    }
}
