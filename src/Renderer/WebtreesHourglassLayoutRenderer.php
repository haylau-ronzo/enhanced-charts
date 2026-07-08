<?php

declare(strict_types=1);

namespace EnhancedCharts\Renderer;

use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Individual;
use Illuminate\Support\Collection;

use function array_count_values;
use function array_filter;
use function array_key_exists;
use function array_map;
use function array_values;
use function count;
use function in_array;
use function intdiv;
use function max;
use function strip_tags;
use function trim;

final class WebtreesHourglassLayoutRenderer
{
    /**
     * @var array<int,string>
     */
    private array $expandedAncestorXrefs = [];

    /**
     * @var array<int,string>
     */
    private array $expandedDescendantXrefs = [];

    private int $ancestorGenerationCap = 4;

    private int $descendantGenerationCap = 3;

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

        $ancestor_generations   = max(0, (int) ($settings['ancestor_generations'] ?? '2'));
        $descendant_generations = max(0, (int) ($settings['descendant_generations'] ?? '1'));
        $this->ancestorGenerationCap = max($ancestor_generations, (int) ($settings['_ancestor_generation_cap'] ?? 4));
        $this->descendantGenerationCap = max($descendant_generations, (int) ($settings['_descendant_generation_cap'] ?? 3));
        $this->expandedAncestorXrefs = array_values(array_filter(
            is_array($settings['_expanded_ancestor_xrefs'] ?? null) ? $settings['_expanded_ancestor_xrefs'] : [],
            static fn (mixed $xref): bool => is_string($xref) && $xref !== ''
        ));
        $this->expandedDescendantXrefs = array_values(array_filter(
            is_array($settings['_expanded_descendant_xrefs'] ?? null) ? $settings['_expanded_descendant_xrefs'] : [],
            static fn (mixed $xref): bool => is_string($xref) && $xref !== ''
        ));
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
        $coordinate_layout  = $this->buildCoordinateLayout($root_card, $parents, $root_families);
        $coordinate_edges   = $this->buildCoordinateEdges($coordinate_layout);
        $visual_card_counts = array_count_values($this->stats['visual_card_xrefs']);
        $duplicate_cards    = array_filter($visual_card_counts, static fn (int $count): bool => $count > 1);

        return [
            'root'             => $root_card,
            'siblings'         => $siblings['cards'],
            'sibling_reason'   => $siblings['reason'],
            'root_families'    => $root_families,
            'parents'          => $parents,
            'coordinate_layout' => $coordinate_layout,
            'coordinate_edges'  => $coordinate_edges,
            'coordinate_debug'  => $this->buildCoordinateDebug([...$coordinate_layout, 'edges' => $coordinate_edges]),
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
            $spouse       = $family->spouse($root);
            $spouse_name  = $spouse instanceof Individual && $spouse->canShow()
                ? trim(strip_tags($spouse->fullName()))
                : '';

            if ($include_spouses) {
                if ($spouse instanceof Individual) {
                    $spouse_cards[] = $this->formatCard($spouse, $settings, false, 'spouse');
                } else {
                    $this->stats['private_or_unavailable_skipped']++;
                }
            }

            $families[] = [
                'family_xref' => $family->xref(),
                'spouse_name' => $spouse_name,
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

            $expand_branch = $current_depth < $this->descendantGenerationCap && in_array($child->xref(), $this->expandedDescendantXrefs, true);
            $nodes[] = [
                'person'               => $this->formatCard($child, $settings, false, 'descendant'),
                'spouses'              => $spouse_cards,
                'children'             => ($remaining_depth > 1 || $expand_branch)
                    ? $this->buildChildren(
                        $grandchildren,
                        max(1, $remaining_depth - 1),
                        $include_spouses,
                        $settings,
                        $current_depth + 1,
                        $next_person_path,
                        $next_family_path
                    )
                    : [],
                'has_more_descendants' => !$expand_branch
                    && $current_depth < $this->descendantGenerationCap
                    && $remaining_depth <= 1
                    && $grandchildren->isNotEmpty(),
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
    private function buildParents(Family $family, int $generations, array $settings, int $current_generation = 1): array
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

        $expand_husband_branch = $husband instanceof Individual
            && $husband_family instanceof Family
            && $current_generation < $this->ancestorGenerationCap
            && in_array($husband->xref(), $this->expandedAncestorXrefs, true);
        $expand_wife_branch = $wife instanceof Individual
            && $wife_family instanceof Family
            && $current_generation < $this->ancestorGenerationCap
            && in_array($wife->xref(), $this->expandedAncestorXrefs, true);

        return [
            'family_xref'      => $family->xref(),
            'husband'          => $this->formatCardOrNull($husband, $settings, 'ancestor'),
            'wife'             => $this->formatCardOrNull($wife, $settings, 'ancestor'),
            'husband_parent_family_xref' => $husband_family instanceof Family ? $husband_family->xref() : null,
            'wife_parent_family_xref'    => $wife_family instanceof Family ? $wife_family->xref() : null,
            'husband_parents'  => $husband_family instanceof Family && ($generations > 1 || $expand_husband_branch)
                ? $this->buildParents($husband_family, max(1, $generations - 1), $settings, $current_generation + 1)
                : null,
            'wife_parents'     => $wife_family instanceof Family && ($generations > 1 || $expand_wife_branch)
                ? $this->buildParents($wife_family, max(1, $generations - 1), $settings, $current_generation + 1)
                : null,
            'has_more_husband' => $husband_family instanceof Family
                && $current_generation < $this->ancestorGenerationCap
                && $generations <= 1
                && !$expand_husband_branch,
            'has_more_wife'    => $wife_family instanceof Family
                && $current_generation < $this->ancestorGenerationCap
                && $generations <= 1
                && !$expand_wife_branch,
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

    /**
     * @param array<string,mixed> $root_card
     * @param array<string,mixed>|null $parents
     * @param array<int,array<string,mixed>> $root_families
     *
     * @return array<string,mixed>
     */
    private function buildCoordinateLayout(array $root_card, array|null $parents, array $root_families): array
    {
        $ancestor_tree = $this->coordinateAncestorBranch($parents, 1, 0, '');

        return [
            'root'              => [
                'card'           => $root_card,
                'col'            => 0,
                'generation_col' => 0,
                'row'            => 0,
                'lane'           => 'root',
            ],
            'ancestors'         => [
                'tree'  => $ancestor_tree,
                'cards' => $this->flattenAncestorBranch($ancestor_tree),
            ],
            'root_family_bands' => $this->coordinateRootFamilyBands($root_families),
        ];
    }

    /**
     * @param array<string,mixed> $layout
     *
     * @return array<int,array<string,mixed>>
     */
    private function buildCoordinateEdges(array $layout): array
    {
        $edges = [];
        $root  = $layout['root'] ?? null;

        if (!is_array($root)) {
            return [];
        }

        $this->appendAncestorEdges($edges, $root, $layout['ancestors']['tree'] ?? null, 'root_to_parent');

        foreach ($layout['root_family_bands'] ?? [] as $band) {
            if (!is_array($band)) {
                continue;
            }

            $family_anchor = [
                'family_xref' => $band['family_xref'] ?? null,
                'col'         => (int) ($band['spouse_col'] ?? 0),
                'row'         => (int) ($band['spouse_row'] ?? 0),
                'lane'        => (string) ($band['spouse_lane'] ?? 'spouse'),
            ];

            $edges[] = $this->coordinateEdge(
                'root_to_family',
                $root,
                $family_anchor,
                [
                    'group_key' => 'family-row:' . (string) ($band['family_xref'] ?? $family_anchor['row']),
                ]
            );

            $children = $band['children'] ?? [];
            if (is_array($children) && $children !== []) {
                foreach ($children as $child) {
                    if (!is_array($child)) {
                        continue;
                    }

                    $edges[] = $this->coordinateEdge(
                        'family_to_child',
                        $family_anchor,
                        $child,
                        [
                            'family_xref' => $band['family_xref'] ?? null,
                            'group_key'   => 'family-children:' . (string) ($band['family_xref'] ?? $family_anchor['row']),
                        ]
                    );

                    $this->appendDescendantEdges($edges, $child);
                }
            }
        }

        return $edges;
    }

    /**
     * @param array<string,mixed>|null $branch
     *
     * @return array<int,array<string,mixed>>
     */
    private function flattenAncestorBranch(array|null $branch): array
    {
        if (!is_array($branch)) {
            return [];
        }

        $cards = [];

        foreach (['husband', 'wife'] as $side) {
            $card = $branch[$side] ?? null;

            if (is_array($card)) {
                $cards[] = $card;
            }
        }

        return [
            ...$cards,
            ...$this->flattenAncestorBranch($branch['husband_parents'] ?? null),
            ...$this->flattenAncestorBranch($branch['wife_parents'] ?? null),
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $edges
     * @param array<string,mixed> $child
     * @param array<string,mixed>|null $branch
     */
    private function appendAncestorEdges(array &$edges, array $child, array|null $branch, string $edge_type): void
    {
        if (!is_array($branch)) {
            return;
        }

        $parents = [];
        foreach (['husband', 'wife'] as $side) {
            if (is_array($branch[$side] ?? null)) {
                $parents[] = $branch[$side];
            }
        }

        if ($parents === []) {
            return;
        }

        $child_xref = (string) (($child['card']['xref'] ?? $child['xref'] ?? 'child') ?: 'child');
        $group_key  = 'ancestor:' . $child_xref . ':' . (string) ($branch['col'] ?? ($child['col'] ?? 0));

        foreach ($parents as $parent) {
            $edges[] = $this->coordinateEdge(
                $edge_type,
                $child,
                $parent,
                ['group_key' => $group_key]
            );
        }

        if (is_array($branch['husband'] ?? null)) {
            $this->appendAncestorEdges(
                $edges,
                $branch['husband'],
                $branch['husband_parents'] ?? null,
                'ancestor_parent_child'
            );
        }

        if (is_array($branch['wife'] ?? null)) {
            $this->appendAncestorEdges(
                $edges,
                $branch['wife'],
                $branch['wife_parents'] ?? null,
                'ancestor_parent_child'
            );
        }
    }

    /**
     * @param array<int,array<string,mixed>> $edges
     * @param array<string,mixed> $parent
     */
    private function appendDescendantEdges(array &$edges, array $parent): void
    {
        $descendants = $parent['descendants'] ?? [];

        if (!is_array($descendants) || $descendants === []) {
            return;
        }

        $parent_xref = (string) (($parent['card']['xref'] ?? $parent['xref'] ?? 'descendant') ?: 'descendant');
        $group_key   = 'descendants:' . $parent_xref;

        foreach ($descendants as $descendant) {
            if (!is_array($descendant)) {
                continue;
            }

            $edges[] = $this->coordinateEdge(
                'child_to_descendant',
                $parent,
                $descendant,
                ['group_key' => $group_key]
            );

            $this->appendDescendantEdges($edges, $descendant);
        }
    }

    /**
     * @param array<string,mixed>|null $parents
     *
     * @return array<string,mixed>|null
     */
    private function coordinateAncestorBranch(array|null $parents, int $col, int $center_row, string $slot_path): array|null
    {
        if (!is_array($parents)) {
            return null;
        }

        $husband_card = $parents['husband'] ?? null;
        $wife_card    = $parents['wife'] ?? null;

        $husband_slot_path = $slot_path . 'F';
        $wife_slot_path    = $slot_path . 'M';
        $husband_occupancy = is_array($husband_card)
            ? $this->ancestorSubtreeOccupancy($husband_card, $parents['husband_parents'] ?? null)
            : [];
        $wife_occupancy = is_array($wife_card)
            ? $this->ancestorSubtreeOccupancy($wife_card, $parents['wife_parents'] ?? null)
            : [];

        if ($husband_occupancy === [] && $wife_occupancy === []) {
            return null;
        }
        $husband_row = null;
        $wife_row    = null;
        $band_start  = $center_row;
        $band_end    = $center_row;

        if ($husband_occupancy !== [] && $wife_occupancy !== []) {
            $pair_gap    = $this->ancestorPairGapForOccupancies($husband_occupancy, $wife_occupancy);
            $husband_row = $center_row - $pair_gap;
            $wife_row    = $center_row + $pair_gap;

            [$husband_start, $husband_end] = $this->ancestorOccupancyBounds($husband_occupancy, $husband_row);
            [$wife_start, $wife_end]       = $this->ancestorOccupancyBounds($wife_occupancy, $wife_row);

            $band_start = min($husband_start, $wife_start);
            $band_end   = max($husband_end, $wife_end);
        } elseif ($husband_occupancy !== []) {
            $husband_row = $center_row - $this->ancestorPairGap();
            [$band_start, $band_end] = $this->ancestorOccupancyBounds($husband_occupancy, $husband_row);
        } elseif ($wife_occupancy !== []) {
            $wife_row = $center_row + $this->ancestorPairGap();
            [$band_start, $band_end] = $this->ancestorOccupancyBounds($wife_occupancy, $wife_row);
        }

        $husband_parents = $this->coordinateAncestorBranch(
            $parents['husband_parents'] ?? null,
            $col + 1,
            $husband_row ?? $center_row,
            $husband_slot_path
        );
        $wife_parents = $this->coordinateAncestorBranch(
            $parents['wife_parents'] ?? null,
            $col + 1,
            $wife_row ?? $center_row,
            $wife_slot_path
        );

        return [
            'family_xref'     => $parents['family_xref'] ?? null,
            'col'             => $col,
            'slot_path'       => $slot_path,
            'center_row'      => $center_row,
            'band_start_row'  => $band_start,
            'band_end_row'    => $band_end,
            'span'            => $band_end - $band_start + 1,
            'husband'         => $this->coordinateAncestorCard(
                $husband_card,
                $col,
                $husband_row ?? $center_row,
                'husband',
                $parents['husband_parent_family_xref'] ?? null,
                (bool) ($parents['has_more_husband'] ?? false),
                $husband_slot_path
            ),
            'wife'            => $this->coordinateAncestorCard(
                $wife_card,
                $col,
                $wife_row ?? $center_row,
                'wife',
                $parents['wife_parent_family_xref'] ?? null,
                (bool) ($parents['has_more_wife'] ?? false),
                $wife_slot_path
            ),
            'husband_parents' => $husband_parents,
            'wife_parents'    => $wife_parents,
        ];
    }

    /**
     * @param array<string,mixed>|null $parents
     */
    private function ancestorNodeSpan(array|null $parents): int
    {
        if (!is_array($parents)) {
            return 1;
        }

        $occupancy = $this->ancestorBranchOccupancy($parents);

        if ($occupancy === []) {
            return 1;
        }

        [$start, $end] = $this->ancestorOccupancyBounds($occupancy, 0);

        return max(1, $end - $start + 1);
    }

    private function ancestorPairGap(): int
    {
        return 1;
    }

    /**
     * @param array<int,array<int,true>> $husband_occupancy
     * @param array<int,array<int,true>> $wife_occupancy
     */
    private function ancestorPairGapForOccupancies(array $husband_occupancy, array $wife_occupancy): int
    {
        $gap = $this->ancestorPairGap();

        while (true) {
            $shifted_husband = $this->shiftAncestorOccupancy($husband_occupancy, 0, -$gap);
            $shifted_wife    = $this->shiftAncestorOccupancy($wife_occupancy, 0, $gap);
            [$husband_start, $husband_end] = $this->ancestorOccupancyBounds($shifted_husband, 0);
            [$wife_start, $wife_end]       = $this->ancestorOccupancyBounds($shifted_wife, 0);

            if ($husband_end < $wife_start) {
                break;
            }

            $gap++;
        }

        return $gap;
    }

    /**
     * @param array<string,mixed>|null $card
     * @param array<string,mixed>|null $parents
     *
     * @return array<int,array<int,true>>
     */
    private function ancestorSubtreeOccupancy(array|null $card, array|null $parents): array
    {
        if (!is_array($card)) {
            return [];
        }

        $occupancy = [
            0 => [0 => true],
        ];

        if (!is_array($parents)) {
            return $occupancy;
        }

        return $this->mergeAncestorOccupancy($occupancy, $this->ancestorBranchOccupancy($parents), 1, 0);
    }

    /**
     * @param array<string,mixed> $parents
     *
     * @return array<int,array<int,true>>
     */
    private function ancestorBranchOccupancy(array $parents): array
    {
        $husband_occupancy = $this->ancestorSubtreeOccupancy($parents['husband'] ?? null, $parents['husband_parents'] ?? null);
        $wife_occupancy    = $this->ancestorSubtreeOccupancy($parents['wife'] ?? null, $parents['wife_parents'] ?? null);

        if ($husband_occupancy === [] && $wife_occupancy === []) {
            return [];
        }

        if ($husband_occupancy !== [] && $wife_occupancy !== []) {
            $gap = $this->ancestorPairGapForOccupancies($husband_occupancy, $wife_occupancy);

            return $this->mergeAncestorOccupancy(
                $this->shiftAncestorOccupancy($husband_occupancy, 0, -$gap),
                $this->shiftAncestorOccupancy($wife_occupancy, 0, $gap),
                0,
                0
            );
        }

        if ($husband_occupancy !== []) {
            return $this->shiftAncestorOccupancy($husband_occupancy, 0, -$this->ancestorPairGap());
        }

        return $this->shiftAncestorOccupancy($wife_occupancy, 0, $this->ancestorPairGap());
    }

    /**
     * @param array<int,array<int,true>> $left
     * @param array<int,array<int,true>> $right
     */
    private function ancestorOccupanciesOverlap(array $left, array $right): bool
    {
        foreach ($left as $col => $rows) {
            if (!isset($right[$col])) {
                continue;
            }

            foreach ($rows as $row => $present) {
                if ($present && isset($right[$col][$row])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array<int,array<int,true>> $left
     * @param array<int,array<int,true>> $right
     *
     * @return array<int,array<int,true>>
     */
    private function mergeAncestorOccupancy(array $left, array $right, int $col_shift, int $row_shift): array
    {
        $merged = $left;

        foreach ($right as $col => $rows) {
            $target_col = $col + $col_shift;

            foreach ($rows as $row => $present) {
                if ($present) {
                    $merged[$target_col][$row + $row_shift] = true;
                }
            }
        }

        return $merged;
    }

    /**
     * @param array<int,array<int,true>> $occupancy
     *
     * @return array<int,array<int,true>>
     */
    private function shiftAncestorOccupancy(array $occupancy, int $col_shift, int $row_shift): array
    {
        return $this->mergeAncestorOccupancy([], $occupancy, $col_shift, $row_shift);
    }

    /**
     * @param array<int,array<int,true>> $occupancy
     *
     * @return array{0:int,1:int}
     */
    private function ancestorOccupancyBounds(array $occupancy, int $center_row): array
    {
        $rows = [];

        foreach ($occupancy as $col_rows) {
            foreach ($col_rows as $row => $present) {
                if ($present) {
                    $rows[] = $row + $center_row;
                }
            }
        }

        return [min($rows), max($rows)];
    }

    /**
     * @return array{0:int,1:int}
     */
    private function ancestorBandBounds(int $center_row, int $span): array
    {
        $start = $center_row - intdiv($span - 1, 2);
        $end   = $start + $span - 1;

        return [$start, $end];
    }

    /**
     * @param array<string,mixed>|null $card
     *
     * @return array<string,mixed>|null
     */
    private function coordinateAncestorCard(
        array|null $card,
        int $col,
        int $row,
        string $side,
        string|null $parent_family_xref,
        bool $has_more,
        string $slot_path
    ): array|null {
        if (!is_array($card)) {
            return null;
        }

        return [
            'card'               => $card,
            'col'                => $col,
            'generation_col'     => $col,
            'generation'         => strlen($slot_path),
            'row'                => $row,
            'lane'               => 'ancestor',
            'side'               => $side,
            'slot_path'          => $slot_path,
            'parent_family_xref' => $parent_family_xref,
            'has_more_parents'   => $has_more,
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $root_families
     *
     * @return array<int,array<string,mixed>>
     */
    private function coordinateRootFamilyBands(array $root_families): array
    {
        $visible_families = array_values(array_filter(
            $root_families,
            static fn (array $family): bool => ($family['children'] ?? []) !== [] || is_array($family['spouses'][0] ?? null)
        ));

        if ($visible_families === []) {
            return [];
        }

        $spans = array_map(fn (array $family): int => $this->rootFamilyBandSpan($family), $visible_families);
        $cursor = 0 - intdiv(array_sum($spans) - 1, 2);
        $bands  = [];

        $family_count = count($visible_families);

        foreach ($visible_families as $index => $family) {
            $span            = $spans[$index];
            $band_start_row  = $cursor;
            $band_end_row    = $cursor + $span - 1;
            $spouse_card     = $family['spouses'][0] ?? null;
            $has_children    = is_array($family['children'] ?? null) && ($family['children'] ?? []) !== [];
            $children_coords = $this->coordinateDescendantNodes($family['children'] ?? [], -1, $band_start_row, false);
            $spouse_row      = $this->resolveRootSpouseRow(
                $this->descendantSiblingMidpoint($children_coords, $band_start_row, $band_end_row),
                $this->descendantSiblingBounds($children_coords, $band_start_row, $band_end_row)
            );
            $bands[]         = [
                'family_xref'           => $family['family_xref'] ?? null,
                'spouse_name'           => $family['spouse_name'] ?? '',
                'spouse_card'           => is_array($spouse_card) ? $spouse_card : null,
                'spouse_col'            => 0,
                'spouse_generation_col' => 0,
                'spouse_row'            => $spouse_row,
                'spouse_lane'           => 'spouse',
                'band_start_row'        => $band_start_row,
                'band_end_row'          => $band_end_row,
                'children'              => $children_coords,
            ];
            $cursor += $span;

            if ($index + 1 < $family_count) {
                $cursor += 1;
            }
        }

        return $bands;
    }

    /**
     * @param array<string,mixed> $family
     */
    private function rootFamilyBandSpan(array $family): int
    {
        $children = $family['children'] ?? [];

        if (!is_array($children) || $children === []) {
            return 1;
        }

        $child_spans = array_map(fn (array $child): int => $this->descendantNodeSpan($child), $children);
        return array_sum($child_spans);
    }

    /**
     * @param array<int,array<string,mixed>> $children
     *
     * @return array<int,array<string,mixed>>
     */
    private function coordinateDescendantNodes(array $children, int $col, int $start_row, bool $add_sibling_gaps = true): array
    {
        if (count($children) === 2) {
            return $this->coordinateDescendantPairNodes($children, $col, $start_row);
        }

        $nodes       = [];
        $cursor      = $start_row;
        $child_count = count($children);

        foreach ($children as $index => $child) {
            $span           = $this->descendantNodeSpan($child);
            $band_start_row = $cursor;
            $band_end_row   = $cursor + $span - 1;
            $nodes[]        = $this->coordinateDescendantNode($child, $col, $band_start_row, $band_end_row);
            $cursor += $span;

            if ($add_sibling_gaps && $index + 1 < $child_count) {
                $cursor += 1;
            }
        }

        return $nodes;
    }

    /**
     * @param array<int,array<string,mixed>> $children
     *
     * @return array<int,array<string,mixed>>
     */
    private function coordinateDescendantPairNodes(array $children, int $col, int $start_row): array
    {
        $allocated_span = $this->descendantChildrenGroupSpan($children);
        $band_end_row = $start_row + $allocated_span - 1;
        $center_row = $this->midpointRow($start_row, $band_end_row);

        return [
            $this->coordinateDescendantNodeAtCenter(
                $children[0],
                $col,
                $center_row
            ),
            $this->coordinateDescendantNodeAtCenter(
                $children[1],
                $col,
                $center_row + 1
            ),
        ];
    }

    /**
     * @param array<string,mixed> $child
     *
     * @return array<string,mixed>
     */
    private function coordinateDescendantNode(array $child, int $col, int $band_start_row, int $band_end_row): array
    {
        $center_row = $this->midpointRow($band_start_row, $band_end_row);
        $descendants = $this->coordinateDescendantChildrenAroundCenter($child['children'] ?? [], $col - 1, $center_row);
        [$resolved_start_row, $resolved_end_row] = $this->descendantNodeBounds($center_row, $descendants);

        return [
            'card'                 => $child['person'],
            'col'                  => $col,
            'generation_col'       => $col,
            'row'                  => $center_row,
            'lane'                 => 'descendant',
            'band_start_row'       => $resolved_start_row,
            'band_end_row'         => $resolved_end_row,
            'spouse_cards'         => $child['spouses'] ?? [],
            'has_more_descendants' => (bool) ($child['has_more_descendants'] ?? false),
            'descendants'          => $descendants,
        ];
    }

    /**
     * @param array<string,mixed> $child
     *
     * @return array<string,mixed>
     */
    private function coordinateDescendantNodeAtCenter(array $child, int $col, int $center_row): array
    {
        $descendants = $this->coordinateDescendantChildrenAroundCenter($child['children'] ?? [], $col - 1, $center_row);
        [$band_start_row, $band_end_row] = $this->descendantNodeBounds($center_row, $descendants);

        return [
            'card'                 => $child['person'],
            'col'                  => $col,
            'generation_col'       => $col,
            'row'                  => $center_row,
            'lane'                 => 'descendant',
            'band_start_row'       => $band_start_row,
            'band_end_row'         => $band_end_row,
            'spouse_cards'         => $child['spouses'] ?? [],
            'has_more_descendants' => (bool) ($child['has_more_descendants'] ?? false),
            'descendants'          => $descendants,
        ];
    }

    /**
     * @param array<string,mixed> $node
     */
    private function descendantNodeSpan(array $node): int
    {
        $children = $node['children'] ?? [];

        if (!is_array($children) || $children === []) {
            return 1;
        }

        if (count($children) === 2) {
            $child_spans = array_map(fn (array $child): int => $this->descendantNodeSpan($child), $children);
            [$first_start, , , $second_end] = $this->descendantPairBandOffsets($child_spans[0], $child_spans[1]);

            return max(1, $second_end - $first_start + 1);
        }

        $child_spans = array_map(fn (array $child): int => $this->descendantNodeSpan($child), $children);
        $gap_count   = max(0, count($child_spans) - 1);

        return max(1, array_sum($child_spans) + $gap_count);
    }

    /**
     * @return array{0:int,1:int,2:int,3:int}
     */
    private function descendantPairBandOffsets(int $first_span, int $second_span): array
    {
        $first_row = -max(1, intdiv($first_span, 2));
        $second_row = max(1, intdiv($second_span, 2));
        $first_start = $first_row - intdiv($first_span - 1, 2);
        $first_end = $first_start + $first_span - 1;
        $second_start = $second_row - intdiv($second_span - 1, 2);
        $second_end = $second_start + $second_span - 1;

        return [$first_start, $first_end, $second_start, $second_end];
    }

    /**
     * @param array<int,array<string,mixed>> $children
     *
     * @return array<int,array<string,mixed>>
     */
    private function coordinateDescendantChildrenAroundCenter(array $children, int $col, int $center_row): array
    {
        if ($children === []) {
            return [];
        }

        $span = $this->descendantChildrenGroupSpan($children);
        $start_row = $center_row - intdiv($span - 1, 2);

        return $this->coordinateDescendantNodes($children, $col, $start_row, false);
    }

    /**
     * @param array<int,array<string,mixed>> $children
     */
    private function descendantChildrenGroupSpan(array $children): int
    {
        if ($children === []) {
            return 0;
        }

        $child_spans = array_map(fn (array $child): int => $this->descendantNodeSpan($child), $children);
        return max(1, array_sum($child_spans));
    }

    /**
     * @param array<int,array<string,mixed>> $descendants
     *
     * @return array{0:int,1:int}
     */
    private function descendantNodeBounds(int $center_row, array $descendants): array
    {
        $rows = [$center_row];

        foreach ($descendants as $descendant) {
            if (!is_array($descendant)) {
                continue;
            }

            $rows[] = (int) ($descendant['band_start_row'] ?? $descendant['row'] ?? $center_row);
            $rows[] = (int) ($descendant['band_end_row'] ?? $descendant['row'] ?? $center_row);
        }

        return [min($rows), max($rows)];
    }

    private function midpointRow(int $start_row, int $end_row): int
    {
        return $start_row + intdiv($end_row - $start_row, 2);
    }

    /**
     * @param array<int,array<string,mixed>> $children
     */
    private function descendantSiblingMidpoint(array $children, int $fallback_start_row, int $fallback_end_row): int
    {
        if ($children === []) {
            return $this->midpointRow($fallback_start_row, $fallback_end_row);
        }

        $rows = array_map(static fn (array $child): int => (int) ($child['row'] ?? 0), $children);

        return $this->midpointRow(min($rows), max($rows));
    }

    /**
     * @param array{0:int,1:int} $direct_child_bounds
     */
    private function resolveRootSpouseRow(int $preferred_row, array $direct_child_bounds): int
    {
        if ($preferred_row !== 0) {
            return $preferred_row;
        }

        [$band_start_row, $band_end_row] = $direct_child_bounds;

        if ($band_start_row < 0 && $band_end_row > 0) {
            return 1;
        }

        if ($band_start_row < 0) {
            return -1;
        }

        if ($band_end_row > 0) {
            return 1;
        }

        return 1;
    }

    /**
     * @param array<int,array<string,mixed>> $children
     *
     * @return array{0:int,1:int}
     */
    private function descendantSiblingBounds(array $children, int $fallback_start_row, int $fallback_end_row): array
    {
        if ($children === []) {
            return [$fallback_start_row, $fallback_end_row];
        }

        $rows = array_map(static fn (array $child): int => (int) ($child['row'] ?? 0), $children);

        return [min($rows), max($rows)];
    }

    /**
     * @param array<string,mixed> $from
     * @param array<string,mixed> $to
     * @param array<string,mixed> $meta
     *
     * @return array<string,mixed>
     */
    private function coordinateEdge(string $type, array $from, array $to, array $meta = []): array
    {
        return [
            'type'      => $type,
            'group_key' => $meta['group_key'] ?? null,
            'family_xref' => $meta['family_xref'] ?? ($from['family_xref'] ?? $to['family_xref'] ?? null),
            'from_xref' => $from['card']['xref'] ?? $from['xref'] ?? null,
            'to_xref'   => $to['card']['xref'] ?? $to['xref'] ?? null,
            'from_col'  => (int) ($from['col'] ?? 0),
            'from_row'  => (int) ($from['row'] ?? 0),
            'from_lane' => (string) ($from['lane'] ?? 'root'),
            'to_col'    => (int) ($to['col'] ?? 0),
            'to_row'    => (int) ($to['row'] ?? 0),
            'to_lane'   => (string) ($to['lane'] ?? 'root'),
        ];
    }

    /**
     * @param array<string,mixed> $layout
     *
     * @return array<string,mixed>
     */
    private function buildCoordinateDebug(array $layout): array
    {
        return [
            'root'              => $this->debugCoordinateCard(
                $layout['root']['card'] ?? null,
                $layout['root']['col'] ?? 0,
                $layout['root']['row'] ?? 0,
                [
                    'generation_col' => (int) ($layout['root']['generation_col'] ?? $layout['root']['col'] ?? 0),
                    'lane'           => $layout['root']['lane'] ?? 'root',
                ]
            ),
            'ancestors'         => array_map(
                fn (array $card): array => $this->debugCoordinateCard(
                    $card['card'] ?? null,
                    (int) ($card['col'] ?? 0),
                    (int) ($card['row'] ?? 0),
                    [
                        'generation_col'     => (int) ($card['generation_col'] ?? $card['col'] ?? 0),
                        'generation'         => (int) ($card['generation'] ?? 0),
                        'lane'               => $card['lane'] ?? 'ancestor',
                        'side'               => $card['side'] ?? '',
                        'slot_path'          => $card['slot_path'] ?? '',
                        'parent_family_xref' => $card['parent_family_xref'] ?? null,
                        'has_more_parents'   => (bool) ($card['has_more_parents'] ?? false),
                    ]
                ),
                $layout['ancestors']['cards'] ?? []
            ),
            'root_family_bands' => array_map(
                fn (array $band): array => [
                    'family_xref'    => $band['family_xref'] ?? null,
                    'spouse_name'    => $band['spouse_name'] ?? '',
                    'band_start_row' => $band['band_start_row'] ?? 0,
                    'band_end_row'   => $band['band_end_row'] ?? 0,
                    'spouse'         => $this->debugCoordinateCard(
                        $band['spouse_card'] ?? null,
                        (int) ($band['spouse_col'] ?? 0),
                        (int) ($band['spouse_row'] ?? 0),
                        [
                            'generation_col' => (int) ($band['spouse_generation_col'] ?? $band['spouse_col'] ?? 0),
                            'lane'           => $band['spouse_lane'] ?? 'spouse',
                        ]
                    ),
                    'children'       => $this->debugCoordinateDescendants($band['children'] ?? []),
                ],
                $layout['root_family_bands'] ?? []
            ),
            'edges'             => $layout['edges'] ?? [],
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $nodes
     *
     * @return array<int,array<string,mixed>>
     */
    private function debugCoordinateDescendants(array $nodes): array
    {
        return array_map(
            fn (array $node): array => $this->debugCoordinateCard(
                $node['card'] ?? null,
                (int) ($node['col'] ?? 0),
                (int) ($node['row'] ?? 0),
                [
                    'generation_col'       => (int) ($node['generation_col'] ?? $node['col'] ?? 0),
                    'lane'                 => $node['lane'] ?? 'descendant',
                    'band_start_row'       => $node['band_start_row'] ?? 0,
                    'band_end_row'         => $node['band_end_row'] ?? 0,
                    'has_more_descendants' => (bool) ($node['has_more_descendants'] ?? false),
                    'descendants'          => $this->debugCoordinateDescendants($node['descendants'] ?? []),
                ]
            ),
            $nodes
        );
    }

    /**
     * @param array<string,mixed>|null $card
     * @param array<string,mixed> $extra
     *
     * @return array<string,mixed>|null
     */
    private function debugCoordinateCard(array|null $card, int $col, int $row, array $extra = []): array|null
    {
        if (!is_array($card)) {
            return null;
        }

        return [
            'xref'           => $card['xref'] ?? null,
            'name'           => $card['name'] ?? '',
            'col'            => $col,
            'generation_col' => $extra['generation_col'] ?? $col,
            'row'            => $row,
            ...$extra,
        ];
    }
}
