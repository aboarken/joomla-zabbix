<?php

/**
 * @license GNU General Public License version 2 or later
 */

namespace ZabbixPortal\Component\Zabbix\Administrator\View\Usermappings;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Registry\Registry;
use ZabbixPortal\Component\Zabbix\Administrator\Model\UsermappingsModel;
use ZabbixPortal\Component\Zabbix\Administrator\Support\ComponentAccess;

final class HtmlView extends BaseHtmlView
{
    use ComponentAccess;

    /** @var list<object> */
    public array $items = [];

    public Pagination $pagination;

    public Registry $state;

    public ?Form $filterForm = null;

    /** @var array<string, mixed> */
    public array $activeFilters = [];

    /** Users waiting for approval. */
    public int $pending = 0;

    public function display($tpl = null): void
    {
        // Mappings of Joomla users deleted since: removed before the list is read.
        $removed = $this->zabbix()->getMappingManager()->removeOrphans((int) Factory::getApplication()->getIdentity()?->id);

        if ($removed > 0) {
            Factory::getApplication()->enqueueMessage(Text::plural('COM_ZABBIX_MAPPINGS_N_ORPHANS_REMOVED', $removed), 'info');
        }

        /** @var UsermappingsModel $model */
        $model = $this->getModel();

        $this->items         = $model->getItems() ?: [];
        $this->pagination    = $model->getPagination();
        $this->state         = $model->getState();
        $this->filterForm    = $model->getFilterForm() ?: null;
        $this->activeFilters = $model->getActiveFilters();
        $this->pending       = $model->countPending();

        $this->addToolbar();

        $assets = $this->getDocument()->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('com_zabbix');
        $assets->useStyle('com_zabbix.admin');

        parent::display($tpl);
    }

    private function addToolbar(): void
    {
        ToolbarHelper::title(Text::_('COM_ZABBIX_MAPPINGS_TITLE'), 'users');

        $toolbar = $this->getDocument()->getToolbar();

        $toolbar->addNew('usermap.add');

        $toolbar->standardButton('confirm', 'COM_ZABBIX_MAPPING_CONFIRM')
            ->task('usermap.confirm')
            ->icon('icon-check')
            ->listCheck(true);

        $toolbar->standardButton('suspend', 'COM_ZABBIX_MAPPING_SUSPEND')
            ->task('usermap.suspend')
            ->icon('icon-lock')
            ->listCheck(true);

        $toolbar->standardButton('rematch', 'COM_ZABBIX_MAPPING_REMATCH')
            ->task('usermap.rematch')
            ->icon('icon-refresh')
            ->listCheck(true);

        $toolbar->standardButton('remove', 'COM_ZABBIX_MAPPING_REMOVE')
            ->task('usermap.remove')
            ->icon('icon-delete')
            ->listCheck(true);

        // Leaves the component for the administrator dashboard; unsaved changes are discarded.
        $toolbar->linkButton('close', 'JTOOLBAR_CLOSE')
            ->url('index.php')
            ->icon('icon-times');

        $toolbar->preferences('com_zabbix');
    }
}
