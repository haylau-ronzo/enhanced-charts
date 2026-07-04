<?php

declare(strict_types=1);

namespace EnhancedCharts\Renderer;

use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Individual;
use Illuminate\Support\Collection;

use function array_count_values;
use function array_filter;
use function array_key_exists;
use function array_values;
use function count;
use function in_array;
use function max;

final class WebtreesHourglassLayoutRenderer
{
    private PersonBoxFormatter $formatter;

    /**
     * @var array<string,mixed>
     */
    private array $stats = [];

    public function __construct(PersonBoxFormatter $formatter)
    {
        $this->formatter = $formatter;
    }

    /**
     * @param array<string,string> $settings
     *
     * @return array<string,mixed>
     */
    public function render(Individual $root, array $settings): array
    {
        $this->initializeStats();

        $ancestor_generations   = max(0, (int) ($settings['ancestor_generations'] ?? '2') - 1);
        $descendant_generations = max(0, (int) ($settings['descendant_generations'] ?? '1'));
        $include_spouses        = ($settings['include_spouses'] ?? '0') === '1';
        $include_siblings       = ($settings['include_siblings'] ?? '0') === '1';

        $root_families = $this->buildRootFamilies(
            $root,
            $descendant_generations,
            $include_spouses,
            $settings
        );

        $siblings = $this->buildSiblings($root, $include_siblings, $settings);

        $parents = null;
        $parent_family = $root->childFamilies()->first();

        if ($parent_family instanceof Family) {
            $parents = $this->buildParents($parent_family, $ancestor_generations, $settings);
        }

        $root_card          = $this->formatCard($root, $settings, true, 'root');
        $visual_card_counts = array_count_values($this->stats['visual_card_xrefs']);
        $duplicate_cards    = array_filter($visual_card_counts, static fn (int $count): bool => $count > 1);

        return [
            'root'             => $root_card,
            'siblings'         => $siblings['cards'],
            'sibling_reason'   => $siblings['reason'],
            'root_families'    => $root_families,
            'parents'          => $parents,
            'baseline_sources' => [
                'app/Module/HourglassChartModule.php',
                'resources/views/modules/hourglass-chart/chart.phtml',
                'resources/views/modules/hourglass-chart/children.phtml',
                'resources/views/modules/hourglass-chart/parents.phtml',
                'resources/views/chart-box.phtml',
            ],
            'stats'            => [
                'individual_count'               => count($this->stats['individuals_rendered']),
                'individual_xrefs'               => array_values($this->stats['individuals_rendered']),
                'family_count'                   => count($this->stats['families_rendered']),
                'family_xrefs'                   => array_values($this->stats['families_rendered']),
                'visual_card_count'              => count($this->stats['visual_card_xrefs']),
                'visual_card_counts'             => $visual_card_counts,
                'duplicate_visual_cards'         => $duplicate_cards,
                'root_visual_card_count'         => $visual_card_counts[$root->xref()] ?? 0,
                'root_appears_once_visually'     => ($visual_card_counts[$root->xref()] ?? 0) === 1,
                'private_or_unavailable_skipped' => $this->stats['private_or_unavailable_skipped'],
                'duplicates_avoided'             => $this->stats['duplicates_avoided'],
                'root_family_count'              => $this->stats['root_family_count'],
                'descendant_card_count'          => $this->stats['descendant_card_count'],
                'descendant_max_depth'           => $this->stats['descendant_max_depth'],
                'sibling_xrefs'                  => array_values($this->stats['sibling_xrefs']),
                'sibling_count'                  => count($this->stats['sibling_xrefs']),
                'sibling_parent_family_xrefs'    => array_values($this->stats['sibling_parent_family_xrefs']),
                'sibling_duplicates_avoided'     => $this->stats['sibling_duplicates_avoided'],
                'sibling_reason'                 => $siblings['reason'],
                'single_parent_families'         => $this->stats['single_parent_families'],
            ],
        ];
    }

    /**
     * @param array<string,string> $settings
     *
     * @return array<string,mixed>
     */
    public function buildParentsForExpansion(Family $family, array $settings): array
    {
        $this->initializeStats();

        return $this->buildParents($family, 1, $settings);
    }

    private function initializeStats(): void
    {
        $this->stats = [
            'individuals_rendered'           => [],
            'families_rendered'              => [],
            'visual_card_xrefs'              => [],
            'private_or_unavailable_skipped' => 0,
            'duplicates_avoided'             => 0,
            'root_family_count'              => 0,
            'descendant_card_count'          => 0,
            'descendant_max_depth'           => 0,
            'sibling_xrefs'                  => [],
            'sibling_parent_family_xrefs'    => [],
            'sibling_duplicates_avoided'     => 0,
            'single_parent_families'         => [],
        ];
    }

    /**
     * @param array<string,string> $settings
     *
     * @return array<int,array<string,mixed>>
     */
    private function buildRootFamilies(Individual $root, int $descendant_generations, bool $include_spouses, array $settings): array
    {
        $families = [];

        foreach ($root->spouseFamilies() as $family) {
            $this->recordFamily($family);
            $this->stats['root_family_count']++;

            $spouse_cards = [];
            if ($include_spouses) {
                $spouse = $family->spouse($root);

                if ($spouse instanceof Individual) {
                    $spouse_cards[] = $this->formatCard($spouse, $settings, false, 'spouse');
                } else {
                    $this->stats['private_or_unavailable_skipped']++;
                }
            }

            $families[] = [
                'family_xref' => $family->xref(),
                'spouses'     => $spouse_cards,
                'children'    => $descendant_generations > 0
                    ? $this->buildChildren(
                        $family->children(),
                        $descendant_generations,
                        $include_spouses,
                        $settings,
                        1,
                        [$root->xref()],
                        [$family->xref()]
                    )
                    : [],
            ];
        }

        return $families;
    }

    /**
     * @param Collection<int,Individual> $children
     * @param array<int,string> $person_path
     * @param array<int,string> $family_path
     * @param array<string,string> $settings
     *
     * @return array<int,array<string,mixed>>
     */
    private function buildChildren(
        Collection $children,
        int $remaining_depth,
        bool $include_spouses,
        array $settings,
        int $current_depth,
        array $person_path,
        array $family_path
    ): array {
        $nodes = [];
        $seen_child_xrefs = [];

        foreach ($children as $child) {
            if (in_array($child->xref(), $person_path, true)) {
                $this->stats['duplicates_avoided']++;
                continue;
            }

            if (array_key_exists($child->xref(), $seen_child_xrefs)) {
                $this->stats['duplicates_avoided']++;
                continue;
            }

            $seen_child_xrefs[$child->xref()] = true;
            $this->stats['descendant_card_count']++;
            $this->stats['descendant_max_depth'] = max($this->stats['descendant_max_depth'], $current_depth);

            $grandchildren = $this->childrenFor($child);
            $spouse_cards  = [];
            $next_family_path = $family_path;

            foreach ($child->spouseFamilies() as $spouse_family) {
                if (in_array($spouse_family->xref(), $family_path, true)) {
                    $this->stats['duplicates_avoided']++;
                    continue;
                }

                $this->recordFamily($spouse_family);
                $next_family_path[] = $spouse_family->xref();
            }

            $next_person_path = $person_path;
            $next_person_path[] = $child->xref();

            $nodes[] = [
                'person'               => $this->formatCard($child, $settings, false, 'descendant'),
                'spouses'              => $spouse_cards,
                'children'             => $remaining_depth > 1
                    ? $this->buildChildren(
                        $grandchildren,
                        $remaining_depth - 1,
                        $include_spouses,
                        $settings,
                        $current_depth + 1,
                        $next_person_path,
                        $next_family_path
                    )
                    : [],
                'has_more_descendants' => $remaining_depth <= 1 && $grandchildren->isNotEmpty(),
            ];
        }

        return $nodes;
    }

    /**
     * @param array<string,string> $settings
     *
     * @return array{cards:array<int,array<string,mixed>>,reason:string}
     */
    private function buildSiblings(Individual $root, bool $include_siblings, array $settings): array
    {
        if (!$include_siblings) {
            return [
                'cards'  => [],
                'reason' => 'disabled',
            ];
        }

        $parent_families = $root->childFamilies();
        if ($parent_families->isEmpty()) {
            return [
                'cards'  => [],
                'reason' => 'no_parent_family',
            ];
        }

        $cards = [];
        $seen_xrefs = [];

        foreach ($parent_families as $family) {
            $this->recordFamily($family);
            $this->stats['sibling_parent_family_xrefs'][$family->xref()] = $family->xref();

            foreach ($family->children() as $sibling) {
                if ($sibling->xref() === $root->xref()) {
                    continue;
                }

                if (array_key_exists($sibling->xref(), $seen_xrefs)) {
                    $this->stats['sibling_duplicates_avoided']++;
                    continue;
                }

                $seen_xrefs[$sibling->xref()] = true;
                $this->stats['sibling_xrefs'][$sibling->xref()] = $sibling->xref();
                $cards[] = $this->formatCard($sibling, $settings, false, 'sibling');
            }
        }

        return [
            'cards'  => $cards,
            'reason' => $cards === [] ? 'no_siblings_found' : 'included',
        ];
    }

    /**
     * @param array<string,string> $settings
     *
     * @return array<string,mixed>
     */
    private function buildParents(Family $family, int $generations, array $settings): array
    {
        $this->recordFamily($family);

        $husband        = $family->husband();
        $wife           = $family->wife();
        $husband_family = $husband instanceof Individual ? $husband->childFamilies()->first() : null;
        $wife_family    = $wife instanceof Individual ? $wife->childFamilies()->first() : null;

        if ($husband === null) {
            $this->stats['private_or_unavailable_skipped']++;
        }

        if ($wife === null) {
            $this->stats['private_or_unavailable_skipped']++;
        }

        $known_parent_xrefs = [];
        if ($husband instanceof Individual) {
            $known_parent_xrefs[] = $husband->xref();
        }
        if ($wife instanceof Individual) {
            $known_parent_xrefs[] = $wife->xref();
        }

        $missing_parent_side = null;
        if ($husband === null && $wife instanceof Individual) {
            $missing_parent_side = 'husband';
        } elseif ($wife === null && $husband instanceof Individual) {
            $missing_parent_side = 'wife';
        }

        if ($missing_parent_side !== null) {
            $this->stats['single_parent_families'][] = [
                'family_xref'                    => $family->xref(),
                'known_parent_xrefs'            => $known_parent_xrefs,
                'missing_parent_side'           => $missing_parent_side,
                'child_xrefs'                   => $family->children()->map(static fn (Individual $child): string => $child->xref())->all(),
                'spouse_placeholder_suppressed' => true,
            ];
        }

        return [
            'family_xref'      => $family->xref(),
            'husband'          => $this->formatCardOrNull($husband, $settings, 'ancestor'),
            'wife'             => $this->formatCardOrNull($wife, $settings, 'ancestor'),
            'husband_parent_family_xref' => $husband_family instanceof Family ? $husband_family->xref() : null,
            'wife_parent_family_xref'    => $wife_family instanceof Family ? $wife_family->xref() : null,
            'husband_parents'  => $husband_family instanceof Family && $generations > 1
                ? $this->buildParents($husband_family, $generations - 1, $settings)
                : null,
            'wife_parents'     => $wife_family instanceof Family && $generations > 1
                ? $this->buildParents($wife_family, $generations - 1, $settings)
                : null,
            'has_more_husband' => $husband_family instanceof Family && $generations <= 1,
            'has_more_wife'    => $wife_family instanceof Family && $generations <= 1,
        ];
    }

    /**
     * @param array<string,string> $settings
     *
     * @return array<string,mixed>|null
     */
    private function formatCardOrNull(Individual|null $individual, array $settings, string $context): array|null
    {
        if (!$individual instanceof Individual) {
            return null;
        }

        return $this->formatCard($individual, $settings, false, $context);
    }

    /**
     * @param array<string,string> $settings
     *
     * @return array<string,mixed>
     */
    private function formatCard(Individual $individual, array $settings, bool $is_root, string $context): array
    {
        $this->stats['individuals_rendered'][$individual->xref()] = $individual->xref();
        $this->stats['visual_card_xrefs'][] = $individual->xref();

        return $this->formatter->format($individual, $settings, $is_root, $context);
    }

    /**
     * @return Collection<int,Individual>
     */
    private function childrenFor(Individual $individual): Collection
    {
        return $individual->spouseFamilies()
            ->map(static fn (Family $family): Collection => $family->children())
            ->flatten();
    }

    private function recordFamily(Family $family): void
    {
        $this->stats['families_rendered'][$family->xref()] = $family->xref();
    }
}
