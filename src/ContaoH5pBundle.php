<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class ContaoH5pBundle extends AbstractBundle
{
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('storage_dir')
                    ->info('Nicht öffentlicher Speicherort für Bibliotheken und Inhalte.')
                    ->defaultValue('%kernel.project_dir%/var/h5p')
                    ->cannotBeEmpty()
                ->end()
                ->integerNode('max_package_size')
                    ->info('Höchstgröße einer .h5p-Datei in Bytes.')
                    ->defaultValue(100 * 1024 * 1024)
                    ->min(1)
                ->end()
                ->integerNode('max_unpacked_size')
                    ->info('Höchstgröße aller entpackten Dateien in Bytes (Schutz vor ZIP-Bomben).')
                    ->defaultValue(500 * 1024 * 1024)
                    ->min(1)
                ->end()
                ->integerNode('max_files')
                    ->info('Höchstzahl der Einträge in einer .h5p-Datei.')
                    ->defaultValue(5000)
                    ->min(1)
                ->end()
                ->enumNode('user_data_storage')
                    ->info('Wo der Fortschritt im Browser gespeichert wird.')
                    ->values(['session', 'local', 'none'])
                    ->defaultValue('session')
                ->end()
                ->integerNode('embed_url_ttl')
                    ->info('Gültigkeit der signierten Player-URLs in Sekunden (gilt für alle Elemente). Die Subdomain selbst steht in System → Einstellungen.')
                    ->defaultValue(14400)
                    ->min(600)
                    ->max(604800)
                ->end()
            ->end()
        ;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('../config/services.yaml');

        $container->parameters()
            ->set('contao_h5p.storage_dir', $config['storage_dir'])
            ->set('contao_h5p.max_package_size', $config['max_package_size'])
            ->set('contao_h5p.max_unpacked_size', $config['max_unpacked_size'])
            ->set('contao_h5p.max_files', $config['max_files'])
            ->set('contao_h5p.user_data_storage', $config['user_data_storage'])
            ->set('contao_h5p.embed_url_ttl', $config['embed_url_ttl'])
        ;
    }
}
