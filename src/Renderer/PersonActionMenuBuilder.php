<?php

declare(strict_types=1);

namespace EnhancedCharts\Renderer;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Menu;
use Fisharebest\Webtrees\Module\ModuleChartInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;

final class PersonActionMenuBuilder
{
    /**
     * @return array<int,array<string,string>>
     */
    public function build(Individual $individual, string $mode): array
    {
        if ($mode === 'none' || !$individual->canShow()) {
            return [];
        }

        $items   = [];
        $items[] = $this->linkItem(I18N::translate('Open individual'), $individual->url(), 'menu-individual');

        if ($mode === 'open_individual_only') {
            return $items;
        }

        $module_service = Registry::container()->get(ModuleService::class);
        $menus = $module_service->findByComponent(ModuleChartInterface::class, $individual->tree(), Auth::user())
            ->map(static fn (ModuleChartInterface $module): Menu|null => $module->chartBoxMenu($individual))
            ->filter();

        foreach ($menus as $menu) {
            $items[] = $this->menuItem($menu);
        }

        foreach ($individual->spouseFamilies() as $family) {
            $items[] = $this->headingItem(I18N::translate('Family with spouse'));
            $items[] = $this->linkItem(I18N::translate('Open family'), $family->url(), 'menu-family');

            $spouse = $family->spouse($individual);
            if ($spouse instanceof Individual && $spouse->canShow()) {
                $items[] = $this->linkItem($spouse->fullName(), $spouse->url(), 'menu-family-spouse');
            }

            foreach ($family->children() as $child) {
                if ($child->canShow()) {
                    $items[] = $this->linkItem($child->fullName(), $child->url(), 'menu-family-child');
                }
            }
        }

        return $items;
    }

    private function menuItem(Menu $menu): array
    {
        return [
            'type'  => 'link',
            'label' => $menu->getLabel(),
            'url'   => $menu->getLink(),
            'class' => trim($menu->getClass()),
        ];
    }

    private function linkItem(string $label, string $url, string $class = ''): array
    {
        return [
            'type'  => 'link',
            'label' => $label,
            'url'   => $url,
            'class' => $class,
        ];
    }

    private function headingItem(string $label): array
    {
        return [
            'type'  => 'heading',
            'label' => $label,
            'url'   => '',
            'class' => '',
        ];
    }
}
