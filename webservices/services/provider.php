<?php
declare(strict_types=1);

use Cmsmanager\Plugin\Webservices\Cmsmanager\Extension\Cmsmanager;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;

defined('_JEXEC') || exit;

return new class implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(PluginInterface::class, static function (Container $container): PluginInterface {
            $plugin = new Cmsmanager((array) PluginHelper::getPlugin('webservices', 'cmsmanager'));
            $plugin->setDispatcher($container->get(DispatcherInterface::class));
            $plugin->setApplication(Factory::getApplication());
            return $plugin;
        });
    }
};
