<?php
/**
 * Copyright (C) 2025 Pixel Développement
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class Pixel_cloudflare extends Module
{
    public const CONFIG_AUTO_PURGE = 'CLOUDFLARE_AUTO_PURGE';

    public const AUTO_PURGE_ALWAYS = 'always';
    public const AUTO_PURGE_BUTTON = 'button';

    /**
     * Module's constructor.
     */
    public function __construct()
    {
        $this->name = 'pixel_cloudflare';
        $this->version = '1.4.0';
        $this->author = 'Pixel Open';
        $this->tab = 'administration';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->trans(
            'Cloudflare',
            [],
            'Modules.Pixelcloudflare.Admin'
        );
        $this->description = $this->trans(
            'Cloudflare API features in Prestashop.',
            [],
            'Modules.Pixelcloudflare.Admin'
        );
        $this->ps_versions_compliancy = [
            'min' => '1.7.6.0',
            'max' => _PS_VERSION_,
        ];
    }

    /***************************/
    /** MODULE INITIALIZATION **/
    /***************************/

    /**
     * Install the module
     *
     * @return bool
     */
    public function install(): bool
    {
        return parent::install() &&
            $this->registerHook('displayDashboardToolbarTopMenu') &&
            $this->registerHook('actionClearCompileCache');
    }

    /**
     * Uninstall the module
     *
     * @return bool
     */
    public function uninstall(): bool
    {
        return parent::uninstall() && $this->deleteConfigurations();
    }

    /**
     * Use the new translation system
     *
     * @return bool
     */
    public function isUsingNewTranslationSystem(): bool
    {
        return true;
    }

    /***********/
    /** HOOKS **/
    /***********/

    /**
     * Clear Cloudflare cache
     *
     * @param mixed[] $params
     *
     * @return void
     * @throws Exception
     */
    public function hookActionClearCompileCache(array $params): void
    {
        if (!$this->canPurge()) {
            return;
        }

        try {
            $result = $this->get('pixel.cloudflare.api')->clearCache();
            foreach (($result['errors'] ?? []) as $error) {
                if (!isset($error['message'])) {
                    continue;
                }
                PrestaShopLogger::addLog(
                    (string)$error['message'],
                    PrestaShopLoggerCore::LOG_SEVERITY_LEVEL_ERROR
                );
            }
            foreach (($result['messages'] ?? []) as $message) {
                if (!isset($message['message'])) {
                    continue;
                }
                PrestaShopLogger::addLog(
                    (string)$message['message'],
                    PrestaShopLoggerCore::LOG_SEVERITY_LEVEL_INFORMATIVE
                );
            }
            if ($result['success'] ?? false) {
                PrestaShopLogger::addLog(
                    $this->trans('Cloudflare cache has been flushed', [],'Modules.Pixelcloudflare.Admin'),
                    PrestaShopLoggerCore::LOG_SEVERITY_LEVEL_INFORMATIVE
                );
            }
        } catch (Throwable $throwable) {
            PrestaShopLogger::addLog(
                $this->trans('Unable to clear Cloudflare cache', [],'Modules.Pixelcloudflare.Admin'),
                PrestaShopLoggerCore::LOG_SEVERITY_LEVEL_ERROR
            );
        }
    }

    /**
     * PrestaShop also clears its cache when a customer group, a catalog price rule, a shop URL
     * or a translation is saved, and after an import
     *
     * @return bool
     */
    protected function canPurge(): bool
    {
        if (Configuration::get(self::CONFIG_AUTO_PURGE) !== self::AUTO_PURGE_BUTTON) {
            return true;
        }

        try {
            $request = $this->get('request_stack')->getCurrentRequest();
        } catch (Throwable $throwable) {
            return false;
        }

        return $request !== null && $request->attributes->get('_route') === 'admin_clear_cache';
    }

    /**
     * Add toolbar buttons
     *
     * @param mixed[] $params
     *
     * @return string
     * @throws Exception
     */
    public function hookDisplayDashboardToolbarTopMenu(array $params): string
    {
        $controller = $this->context->controller;
        $allowed = $controller->controller_type === 'admin' && $controller->php_self === 'AdminPerformance';

        if (!$allowed) {
            return '';
        }

        $buttons = [
            [
                'label' => $this->trans('Clear Cloudflare Cache', [], 'Modules.Pixelcloudflare.Admin'),
                'route' => 'admin_cloudflare_clear_cache',
                'class' => 'btn btn-info',
                'icon'  => 'delete'
            ]
        ];

        return $this->get('twig')->render('@Modules/pixel_cloudflare/views/templates/admin/toolbar.html.twig', [
            'buttons' => $buttons,
        ]);
    }

    /*******************/
    /** CONFIGURATION **/
    /*******************/

    /**
     * Retrieve config fields
     *
     * @return array[]
     */
    protected function getConfigFields(): array
    {
        return [
            'CLOUDFLARE_ZONE_ID' => [
                'type'     => 'text',
                'label'    => $this->trans('Zone ID', [], 'Modules.Pixelcloudflare.Admin'),
                'name'     => 'CLOUDFLARE_ZONE_ID',
                'size'     => 20,
                'required' => true,
            ],
            'CLOUDFLARE_API_AUTHENTICATION_MODE' => [
                'type'     => 'select',
                'label'    => $this->trans('Authentication mode', [], 'Modules.Pixelcloudflare.Admin'),
                'name'     => 'CLOUDFLARE_API_AUTHENTICATION_MODE',
                'required' => true,
                'options' => [
                    'query' => [
                        [
                            'value' => 'api_token',
                            'name'  => $this->trans('API Token', [], 'Modules.Pixelcloudflare.Admin'),
                        ],
                        [
                            'value' => 'api_key',
                            'name'  => $this->trans('Global API Key', [], 'Modules.Pixelcloudflare.Admin'),
                        ],
                    ],
                    'id'   => 'value',
                    'name' => 'name',
                ],
            ],
            'CLOUDFLARE_API_TOKEN' => [
                'type'     => 'password',
                'label'    => $this->trans('API Token', [], 'Modules.Pixelcloudflare.Admin'),
                'name'     => 'CLOUDFLARE_API_TOKEN',
                'size'     => 20,
                'required' => false,
                'desc'     => $this->trans(
                    'A valid token from your Cloudflare Account with permission on "Cache Purge" for "Zone".',
                    [],
                    'Modules.Pixelcloudflare.Admin'
                ) . ' ' . $this->trans('Leave empty to keep the current value.', [], 'Modules.Pixelcloudflare.Admin'),
            ],
            'CLOUDFLARE_API_KEY' => [
                'type'     => 'password',
                'label'    => $this->trans('Global API Key', [], 'Modules.Pixelcloudflare.Admin'),
                'name'     => 'CLOUDFLARE_API_KEY',
                'size'     => 20,
                'required' => false,
                'desc'     => $this->trans('Leave empty to keep the current value.', [], 'Modules.Pixelcloudflare.Admin'),
            ],
            'CLOUDFLARE_ACCOUNT_EMAIL' => [
                'type'     => 'text',
                'label'    => $this->trans('Account Email', [], 'Modules.Pixelcloudflare.Admin'),
                'name'     => 'CLOUDFLARE_ACCOUNT_EMAIL',
                'size'     => 20,
                'required' => false,
            ],
            self::CONFIG_AUTO_PURGE => [
                'type'     => 'select',
                'label'    => $this->trans('Automatic purge', [], 'Modules.Pixelcloudflare.Admin'),
                'name'     => self::CONFIG_AUTO_PURGE,
                'required' => false,
                'options' => [
                    'query' => [
                        [
                            'value' => self::AUTO_PURGE_ALWAYS,
                            'name'  => $this->trans('Each time PrestaShop clears its cache', [], 'Modules.Pixelcloudflare.Admin'),
                        ],
                        [
                            'value' => self::AUTO_PURGE_BUTTON,
                            'name'  => $this->trans('Only with the "Clear cache" button', [], 'Modules.Pixelcloudflare.Admin'),
                        ],
                    ],
                    'id'   => 'value',
                    'name' => 'name',
                ],
                'desc'     => $this->trans(
                    'PrestaShop also clears its cache when a customer group, a catalog price rule, a shop URL or a translation is saved, and after an import.',
                    [],
                    'Modules.Pixelcloudflare.Admin'
                ),
            ],
        ];
    }

    /**
     * This method handles the module's configuration page
     *
     * @return string
     */
    public function getContent(): string
    {
        $output = '';

        if (Tools::isSubmit('submit' . $this->name)) {
            foreach ($this->getConfigFields() as $code => $field) {
                $value = Tools::getValue($code);

                // Prestashop settings
                if ($field['required'] && empty($value)) {
                    return $this->displayError(
                            $this->trans('%field% is empty', ['%field%' => $field['label']], 'Modules.Pixelcloudflare.Admin')
                        ) . $this->displayForm();
                }
                if ($value && ($field['multiple'] ?? false) === true) {
                    $value = join(',', $value);
                }
                if ($field['type'] === 'password' && empty($value)) {
                    // Secrets are never sent back to the form: an empty field keeps the stored value
                    continue;
                }
                Configuration::updateValue($code, $value);
            }

            $output = $this->displayConfirmation($this->trans('Settings updated', [], 'Modules.Pixelcloudflare.Admin'));
        }

        return $output . $this->displayForm();
    }

    /**
     * Builds the configuration form
     *
     * @return string
     */
    public function displayForm(): string
    {
        $form = [
            'form' => [
                'legend' => [
                    'title' => $this->trans('Settings', [], 'Modules.Pixelcloudflare.Admin'),
                ],
                'input' => $this->getConfigFields(),
                'submit' => [
                    'title' => $this->trans('Save', [], 'Modules.Pixelcloudflare.Admin'),
                    'class' => 'btn btn-default pull-right',
                ],
            ],
        ];

        $helper = new HelperForm();

        $helper->table = $this->table;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false) . '&configure=' . $this->name;
        $helper->submit_action = 'submit' . $this->name;

        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');

        foreach ($this->getConfigFields() as $code => $field) {
            // Prestashop settings
            $value = Tools::getValue($code, Configuration::get($code));

            if (!is_array($value) && ($field['multiple'] ?? false) === true) {
                $value = explode(',', (string)$value);
            }

            $helper->fields_value[$field['name']] = $value;
        }

        $form = $helper->generateForm([$form]);
        $script = $this->get('twig')->render('@Modules/pixel_cloudflare/views/templates/admin/config/js.twig');

        return $form . $script;
    }

    /**
     * Delete configurations
     *
     * @return bool
     */
    protected function deleteConfigurations(): bool
    {
        foreach ($this->getConfigFields() as $key => $options) {
            Configuration::deleteByName($key);
        }

        return true;
    }
}
