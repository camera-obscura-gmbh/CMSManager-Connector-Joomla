<?php
declare(strict_types=1);

use Joomla\CMS\DI\Service\Provider\ComponentDispatcherFactory;
use Joomla\CMS\Dispatcher\ComponentDispatcherFactoryInterface;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Extension\MVCComponent;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

defined('_JEXEC') || exit;

return new class implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->registerServiceProvider(new ComponentDispatcherFactory('\\Cmsmanager\\Component\\Cmsmanager'));
        $container->set(ComponentInterface::class, static function (Container $container): ComponentInterface {
            return new MVCComponent($container->get(ComponentDispatcherFactoryInterface::class));
        });
    }
};
