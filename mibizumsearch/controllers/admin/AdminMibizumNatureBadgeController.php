<?php
/**
 * Admin controller for nature (category) badges.
 *
 * Standard PrestaShop list + form CRUD over the MibizumNatureBadge ObjectModel,
 * plus the category links (a category tree) and a catalog reindex when a badge
 * changes so the new look propagates to the documents.
 *
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminMibizumNatureBadgeController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = 'mibizum_nature_badge';
        $this->className = 'MibizumNatureBadge';
        $this->identifier = 'id_nature_badge';
        $this->lang = false;
        $this->context = Context::getContext();

        parent::__construct();

        $this->fields_list = array(
            'id_nature_badge' => array('title' => $this->l('ID'), 'align' => 'center', 'class' => 'fixed-width-xs'),
            'label' => array('title' => $this->l('Label')),
            'slug' => array('title' => $this->l('Slug')),
            'color_hex' => array('title' => $this->l('Color')),
            'sort_priority' => array('title' => $this->l('Priority'), 'align' => 'center', 'class' => 'fixed-width-sm'),
            'active' => array('title' => $this->l('Active'), 'active' => 'status', 'type' => 'bool', 'align' => 'center', 'class' => 'fixed-width-sm'),
        );

        $this->bulk_actions = array(
            'delete' => array('text' => $this->l('Delete selected'), 'confirm' => $this->l('Delete the selected items?'), 'icon' => 'icon-trash'),
        );
        $this->addRowAction('edit');
        $this->addRowAction('delete');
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
        $selectedCategories = array();
        $object = $this->loadObject(true);
        if (Validate::isLoadedObject($object)) {
            $selectedCategories = $object->getCategoryIds();
        }

        $this->fields_form = array(
            'legend' => array('title' => $this->l('Category badge'), 'icon' => 'icon-tags'),
            'input' => array(
                array('type' => 'text', 'label' => $this->l('Label'), 'name' => 'label', 'required' => true),
                array('type' => 'text', 'label' => $this->l('Slug'), 'name' => 'slug', 'required' => true, 'desc' => $this->l('Lowercase identifier, letters, numbers and dashes.')),
                array('type' => 'color', 'label' => $this->l('Background color'), 'name' => 'color_hex'),
                array('type' => 'color', 'label' => $this->l('Text color'), 'name' => 'text_color_hex', 'desc' => $this->l('Leave empty to pick automatically.')),
                array('type' => 'text', 'label' => $this->l('Icon URL'), 'name' => 'icon_url'),
                array('type' => 'select', 'label' => $this->l('Display'), 'name' => 'display_mode', 'options' => array('query' => MibizumBadgeOptions::displayModes(), 'id' => 'id', 'name' => 'name')),
                array('type' => 'select', 'label' => $this->l('Position'), 'name' => 'position', 'options' => array('query' => MibizumBadgeOptions::positions(), 'id' => 'id', 'name' => 'name')),
                array('type' => 'select', 'label' => $this->l('Shape'), 'name' => 'shape', 'options' => array('query' => MibizumBadgeOptions::shapes(), 'id' => 'id', 'name' => 'name')),
                array('type' => 'text', 'label' => $this->l('Priority'), 'name' => 'sort_priority', 'desc' => $this->l('Lower wins when several badges match a product.')),
                array(
                    'type' => 'categories',
                    'label' => $this->l('Categories'),
                    'name' => 'categoryBox',
                    'tree' => array(
                        'id' => 'categoryBox',
                        'use_search' => true,
                        'use_checkbox' => true,
                        'selected_categories' => $selectedCategories,
                    ),
                    'desc' => $this->l('Products in these categories get this badge.'),
                ),
                array(
                    'type' => 'switch', 'label' => $this->l('Active'), 'name' => 'active', 'is_bool' => true,
                    'values' => array(
                        array('id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')),
                        array('id' => 'active_off', 'value' => 0, 'label' => $this->l('No')),
                    ),
                ),
            ),
            'submit' => array('title' => $this->l('Save')),
        );

        return parent::renderForm();
    }

    public function processSave()
    {
        $object = parent::processSave();
        if (Validate::isLoadedObject($object)) {
            $categories = Tools::getValue('categoryBox');
            $object->setCategoryIds(is_array($categories) ? $categories : array());
            MibizumBadgeReindex::enqueue();
        }
        return $object;
    }

    public function processDelete()
    {
        $result = parent::processDelete();
        MibizumBadgeReindex::enqueue();
        return $result;
    }

    public function processBulkDelete()
    {
        $result = parent::processBulkDelete();
        MibizumBadgeReindex::enqueue();
        return $result;
    }
}
