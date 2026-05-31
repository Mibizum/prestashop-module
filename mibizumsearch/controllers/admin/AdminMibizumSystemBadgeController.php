<?php
/**
 * Admin controller for the system badge visuals.
 *
 * The five kinds are fixed (seeded on install), so this is edit only: no add, no
 * delete. Only the look is editable; the behavior (enabled, label, threshold,
 * days) lives in the module configuration.
 *
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminMibizumSystemBadgeController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = 'mibizum_system_badge';
        $this->className = 'MibizumSystemBadge';
        $this->identifier = 'id_system_badge';
        $this->lang = false;
        $this->context = Context::getContext();

        parent::__construct();

        $this->fields_list = array(
            'id_system_badge' => array('title' => $this->l('ID'), 'align' => 'center', 'class' => 'fixed-width-xs'),
            'kind' => array('title' => $this->l('Badge'), 'callback' => 'kindLabel', 'search' => false),
            'color_hex' => array('title' => $this->l('Color')),
            'position' => array('title' => $this->l('Position')),
            'shape' => array('title' => $this->l('Shape')),
        );
        $this->addRowAction('edit');
    }

    public function initToolbar()
    {
        parent::initToolbar();
        // System badges are fixed: no add.
        unset($this->toolbar_btn['new']);
    }

    /**
     * Human label for a system badge kind.
     *
     * @param string $kind
     * @return string
     */
    public function kindLabel($kind)
    {
        $labels = array(
            'stock_out' => $this->l('Out of stock'),
            'stock_low' => $this->l('Last units'),
            'in_offer' => $this->l('On sale'),
            'new' => $this->l('New'),
            'featured' => $this->l('Featured'),
        );
        return isset($labels[$kind]) ? $labels[$kind] : (string) $kind;
    }

    public function initPageHeaderToolbar()
    {
        parent::initPageHeaderToolbar();
        $this->page_header_toolbar_btn['back_to_mibizum'] = array(
            'href' => $this->context->link->getAdminLink('AdminModules') . '&configure=mibizumsearch',
            'desc' => $this->l('Back to Mibizum Search'),
            'icon' => 'process-icon-back',
        );
    }

    public function renderForm()
    {
        $object = $this->loadObject(true);
        $kind = Validate::isLoadedObject($object) ? $object->kind : '';
        $this->fields_value['kind_label'] = '<strong>' . htmlspecialchars($this->kindLabel($kind), ENT_QUOTES, 'UTF-8') . '</strong>';

        $this->fields_form = array(
            'legend' => array('title' => $this->l('System badge look'), 'icon' => 'icon-tags'),
            'input' => array(
                array('type' => 'hidden', 'name' => 'kind'),
                array('type' => 'free', 'label' => $this->l('Badge'), 'name' => 'kind_label'),
                array('type' => 'color', 'label' => $this->l('Background color'), 'name' => 'color_hex'),
                array('type' => 'color', 'label' => $this->l('Text color'), 'name' => 'text_color_hex', 'desc' => $this->l('Leave empty to pick automatically.')),
                array('type' => 'text', 'label' => $this->l('Icon URL'), 'name' => 'icon_url'),
                array('type' => 'select', 'label' => $this->l('Display'), 'name' => 'display_mode', 'options' => array('query' => MibizumBadgeOptions::displayModes(), 'id' => 'id', 'name' => 'name')),
                array('type' => 'select', 'label' => $this->l('Position'), 'name' => 'position', 'options' => array('query' => MibizumBadgeOptions::positions(), 'id' => 'id', 'name' => 'name')),
                array('type' => 'select', 'label' => $this->l('Shape'), 'name' => 'shape', 'options' => array('query' => MibizumBadgeOptions::shapes(), 'id' => 'id', 'name' => 'name')),
            ),
            'submit' => array('title' => $this->l('Save')),
        );

        return parent::renderForm();
    }

    public function processSave()
    {
        $object = parent::processSave();
        MibizumBadgeReindex::enqueue();
        return $object;
    }
}
