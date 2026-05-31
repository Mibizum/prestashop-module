<?php
/**
 * Admin controller for attribute (feature) badges.
 *
 * Each badge maps to a PrestaShop feature; the product's value for that feature
 * becomes the badge label. An optional category filter limits its scope. List +
 * form CRUD over MibizumAttributeBadge, with a reindex on change.
 *
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminMibizumAttributeBadgeController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = 'mibizum_attribute_badge';
        $this->className = 'MibizumAttributeBadge';
        $this->identifier = 'id_attribute_badge';
        $this->lang = false;
        $this->context = Context::getContext();

        parent::__construct();

        $this->fields_list = array(
            'id_attribute_badge' => array('title' => $this->l('ID'), 'align' => 'center', 'class' => 'fixed-width-xs'),
            'id_feature' => array('title' => $this->l('Feature'), 'callback' => 'featureName', 'search' => false),
            'label_fallback' => array('title' => $this->l('Fallback label')),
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

    /**
     * List cell renderer for the feature column.
     *
     * @param int $idFeature
     * @return string
     */
    public function featureName($idFeature)
    {
        $feature = new Feature((int) $idFeature, (int) $this->context->language->id);
        return Validate::isLoadedObject($feature) ? $feature->name : '#' . (int) $idFeature;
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

        $features = Feature::getFeatures((int) $this->context->language->id);
        $featureOptions = array();
        if (is_array($features)) {
            foreach ($features as $feature) {
                $featureOptions[] = array('id_feature' => (int) $feature['id_feature'], 'name' => $feature['name']);
            }
        }

        $this->fields_form = array(
            'legend' => array('title' => $this->l('Feature badge'), 'icon' => 'icon-tags'),
            'input' => array(
                array('type' => 'select', 'label' => $this->l('Feature'), 'name' => 'id_feature', 'required' => true, 'options' => array('query' => $featureOptions, 'id' => 'id_feature', 'name' => 'name'), 'desc' => $this->l('The product value for this feature becomes the badge label.')),
                array('type' => 'text', 'label' => $this->l('Fallback label'), 'name' => 'label_fallback', 'desc' => $this->l('Shown when a product has no value for the feature. Leave empty to skip those products.')),
                array('type' => 'color', 'label' => $this->l('Background color'), 'name' => 'color_hex'),
                array('type' => 'color', 'label' => $this->l('Text color'), 'name' => 'text_color_hex', 'desc' => $this->l('Leave empty to pick automatically.')),
                array('type' => 'text', 'label' => $this->l('Icon URL'), 'name' => 'icon_url'),
                array('type' => 'select', 'label' => $this->l('Display'), 'name' => 'display_mode', 'options' => array('query' => MibizumBadgeOptions::displayModes(), 'id' => 'id', 'name' => 'name')),
                array('type' => 'select', 'label' => $this->l('Position'), 'name' => 'position', 'options' => array('query' => MibizumBadgeOptions::positions(), 'id' => 'id', 'name' => 'name')),
                array('type' => 'select', 'label' => $this->l('Shape'), 'name' => 'shape', 'options' => array('query' => MibizumBadgeOptions::shapes(), 'id' => 'id', 'name' => 'name')),
                array('type' => 'text', 'label' => $this->l('Priority'), 'name' => 'sort_priority'),
                array(
                    'type' => 'categories',
                    'label' => $this->l('Category filter'),
                    'name' => 'categoryBox',
                    'tree' => array(
                        'id' => 'categoryBox',
                        'use_search' => true,
                        'use_checkbox' => true,
                        'selected_categories' => $selectedCategories,
                    ),
                    'desc' => $this->l('Optional. Limit the badge to products in these categories. Leave empty for all.'),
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
