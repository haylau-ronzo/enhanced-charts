<?php

declare(strict_types=1);

namespace EnhancedCharts;

use EnhancedCharts\Renderer\EnhancedHourglassRenderer;
use EnhancedCharts\Renderer\NameText;
use EnhancedCharts\Renderer\PersonBoxFormatter;
use EnhancedCharts\Renderer\WebtreesHourglassLayoutRenderer;
use Fisharebest\Localization\Translation;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\DescendancyChartModule;
use Fisharebest\Webtrees\Module\HourglassChartModule;
use Fisharebest\Webtrees\Module\ModuleBlockInterface;
use Fisharebest\Webtrees\Module\ModuleBlockTrait;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use Fisharebest\Webtrees\Module\PedigreeChartModule;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Session;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Fisharebest\Webtrees\Webtrees;
use Illuminate\Support\Str;
use Psr\Http\Message\ServerRequestInterface;

use function array_map;
use function array_merge;
use function array_unique;
use function array_values;
use function count;
use function e;
use function explode;
use function extract;
use function implode;
use function in_array;
use function is_array;
use function is_file;
use function json_encode;
use function ob_get_clean;
use function ob_start;
use function preg_match;
use function response;
use function sprintf;
use function view;

use const EXTR_OVERWRITE;
use const JSON_THROW_ON_ERROR;

final class EnhancedChartsModule extends AbstractModule implements ModuleBlockInterface, ModuleCustomInterface
{
    use ModuleBlockTrait;
    use ModuleCustomTrait;

    private const VERSION = '0.3.2';
    private const TESTED_WEBTREES_VERSION = '2.2.6';
    private const SUPPORTED_WEBTREES_SERIES = '2.2.x';

    private const DEFAULTS = [
        'chart_type'              => 'enhanced_hourglass',
        'chart_heading'           => 'chart_name',
        'root_xref'               => '',
        'ancestor_generations'    => '2',
        'descendant_generations'  => '2',
        'include_spouses'         => '0',
        'include_siblings'        => '0',
        'person_box_mode'         => 'standard',
        'name_display'            => 'full_name',
        'nickname_display'        => 'webtrees_default',
        'date_display'            => 'years_only',
        'short_date_separator'    => 'slash',
        'photo_display'           => 'none',
        'show_person_actions'     => 'chart_menu',
        'show_xref'               => 'never',
        'text_alignment'          => 'center',
        'card_vertical_alignment' => 'center',
        'card_size'               => 'normal',
        'chart_background_mode'   => 'default',
        'chart_background_custom' => '',
        'chart_grid_lines'        => 'off',
        'font_size'               => 'theme_default',
        'male_card_background'    => 'theme_default',
        'male_card_background_custom' => '',
        'female_card_background'  => 'theme_default',
        'female_card_background_custom' => '',
        'unknown_card_background' => 'theme_default',
        'unknown_card_background_custom' => '',
        'root_card_background'    => 'theme_default',
        'root_card_background_custom' => '',
        'border_colour'           => 'theme_default',
        'border_colour_custom'    => '',
        'border_thickness'        => 'theme_default',
        'connector_colour'        => 'theme_default',
        'connector_colour_custom' => '',
        'connector_thickness'     => 'theme_default',
        'developer_mode'          => '0',
    ];

    private const FIELD_LABELS = [
        'chart_heading'          => 'Chart heading',
        'ancestor_generations'   => 'Ancestor generations',
        'descendant_generations' => 'Descendant generations',
        'include_spouses'        => 'Include spouses',
        'include_siblings'       => 'Include siblings',
        'person_box_mode'        => 'Person-box display mode',
        'name_display'           => 'Name display',
        'nickname_display'       => 'Nickname display',
        'date_display'           => 'Date display',
        'short_date_separator'   => 'Short numeric date separator',
        'photo_display'          => 'Photo display',
        'show_person_actions'    => 'Person actions',
        'show_xref'              => 'Show record ID',
        'text_alignment'         => 'Text alignment',
        'card_vertical_alignment'=> 'Card vertical alignment',
        'card_size'              => 'Card size',
        'chart_background_mode'  => 'Chart background',
        'chart_background_custom'=> 'Custom chart background colour',
        'chart_grid_lines'       => 'Chart grid lines',
        'font_size'              => 'Font size',
        'male_card_background'   => 'Male card background',
        'male_card_background_custom' => 'Custom male card background',
        'female_card_background' => 'Female card background',
        'female_card_background_custom' => 'Custom female card background',
        'unknown_card_background'=> 'Unknown/other card background',
        'unknown_card_background_custom' => 'Custom unknown/other card background',
        'root_card_background'   => 'Root card background',
        'root_card_background_custom' => 'Custom root card background',
        'border_colour'          => 'Border colour',
        'border_colour_custom'   => 'Custom border colour',
        'border_thickness'       => 'Border thickness',
        'connector_colour'       => 'Connector colour',
        'connector_colour_custom'=> 'Custom connector colour',
        'connector_thickness'    => 'Connector thickness',
        'developer_mode'         => 'Developer diagnostics',
    ];

    private string $module_dir;
    private const MAX_ANCESTOR_GENERATIONS = 4;
    private const MAX_DESCENDANT_GENERATIONS = 3;

    public function __construct(string $module_dir)
    {
        $this->module_dir = $module_dir;
    }

    public function title(): string
    {
        return I18N::translate('Enhanced Charts');
    }

    public function description(): string
    {
        return I18N::translate('A configurable tree home-page charts block with built-in chart wrappers plus a module-side Enhanced Hourglass mode based on the built-in webtrees layout.');
    }

    public function customModuleAuthorName(): string
    {
        return 'Ron Taylor';
    }

    public function customModuleVersion(): string
    {
        return self::VERSION;
    }

    public function customModuleSupportUrl(): string
    {
        return '';
    }

    public function resourcesFolder(): string
    {
        return $this->module_dir . '/resources/';
    }

    public function customTranslations(string $language): array
    {
        $candidates = [$language];
        $base_language = explode('-', $language)[0];

        if ($base_language !== $language && $base_language !== '') {
            $candidates[] = $base_language;
        }

        foreach ($candidates as $candidate) {
            $po_file = $this->resourcesFolder() . 'lang/' . $candidate . '.po';

            if (is_file($po_file)) {
                return (new Translation($po_file))->asArray();
            }
        }

        return [];
    }

    public function isTreeBlock(): bool
    {
        return true;
    }

    public function isUserBlock(): bool
    {
        return false;
    }

    public function getBlock(Tree $tree, int $block_id, string $context, array $config = []): string
    {
        $raw_settings   = $this->loadBlockSettings($block_id);
        $settings       = $this->blockConfiguration($tree, $block_id, $raw_settings);
        $settings['_block_id'] = (string) $block_id;
        $saved_root_xref = $raw_settings['root_xref'] ?? '';
        $compatibility  = $this->compatibilityState($tree);

        if (!$compatibility['supported']) {
            $chart_data = $this->compatibilityChartData($compatibility, $settings, $saved_root_xref, $block_id);
            $chart_data['hide_block_heading'] = false;
            $content = $this->renderTemplate('block', [
                'block_id'            => $block_id,
                'individual'          => null,
                'chart_data'          => $chart_data,
                'ignored_options'     => [],
                'show_diagnostics'    => false,
                'compatibility'       => $compatibility,
                'show_compatibility'  => $compatibility['show_warning'],
            ]);

            $title = $this->title();

            if ($context !== self::CONTEXT_EMBED) {
                return view('modules/block-template', [
                    'block'      => Str::kebab($this->name()),
                    'id'         => $block_id,
                    'config_url' => $this->configUrl($tree, $context, $block_id),
                    'title'      => $title,
                    'content'    => $content,
                ]);
            }

            return $content;
        }

        $individual     = Registry::individualFactory()->make($settings['root_xref'], $tree);

        if (!$individual instanceof Individual) {
            $chart_data = $this->missingRootChartData($settings, $saved_root_xref, $block_id);
            $chart_data['diagnostics']['save_diagnostics'] = $this->loadSaveDiagnostics($block_id);
            $chart_data['hide_block_heading'] = false;
            $content = $this->renderTemplate('block', [
                'block_id'          => $block_id,
                'individual'        => null,
                'chart_data'        => $chart_data,
                'ignored_options'   => $this->ignoredConfiguredOptions($settings),
                'show_diagnostics'  => $this->showDiagnostics($settings),
                'compatibility'     => $compatibility,
                'show_compatibility'=> false,
            ]);
            $title   = $this->title();
        } else {
            $chart_data = $this->chartData($individual, $settings);
            $chart_data['diagnostics']['block_id'] = $block_id;
            $chart_data['diagnostics']['save_diagnostics'] = $this->loadSaveDiagnostics($block_id);
            $title      = $chart_data['title'];
            $chart_data['hide_block_heading'] = $title === '';
            $content    = $this->renderTemplate('block', [
                'block_id'         => $block_id,
                'individual'       => $individual,
                'chart_data'       => $chart_data,
                'ignored_options'  => $this->ignoredConfiguredOptions($settings),
                'show_diagnostics' => $this->showDiagnostics($settings),
                'compatibility'    => $compatibility,
                'show_compatibility'=> false,
            ]);
        }

        if ($context !== self::CONTEXT_EMBED) {
            return view('modules/block-template', [
                'block'      => Str::kebab($this->name()),
                'id'         => $block_id,
                'config_url' => $this->configUrl($tree, $context, $block_id),
                'title'      => $title,
                'content'    => $content,
            ]);
        }

        return $content;
    }

    public function editBlockConfiguration(Tree $tree, int $block_id): string
    {
        $raw_settings   = $this->loadBlockSettings($block_id);
        $settings       = $this->blockConfiguration($tree, $block_id, $raw_settings);
        $raw_root_xref  = $raw_settings['root_xref'] ?? '';
        $individual     = $raw_root_xref !== '' ? Registry::individualFactory()->make($raw_root_xref, $tree) : null;
        $resolved_xref  = $settings['root_xref'];
        $resolved_individual = $resolved_xref !== '' ? Registry::individualFactory()->make($resolved_xref, $tree) : null;
        $compatibility  = $this->compatibilityState($tree);

        return $this->renderTemplate('config', [
            'chart_options'          => $this->chartOptions(),
            'chart_heading_options'  => $this->chartHeadingOptions(),
            'settings'               => $settings,
            'default_settings'       => $this->blockConfiguration($tree, $block_id, []),
            'individual'             => $individual,
            'tree'                   => $tree,
            'support_matrix'         => $this->supportMatrix(),
            'support_notes'          => $this->supportNotes(),
            'ancestor_options'       => $this->numberOptions(1, self::MAX_ANCESTOR_GENERATIONS),
            'descendant_options'     => $this->numberOptions(1, self::MAX_DESCENDANT_GENERATIONS),
            'boolean_options'        => $this->booleanOptions(),
            'person_box_options'     => $this->personBoxOptions(),
            'name_display_options'   => $this->nameDisplayOptions(),
            'nickname_display_options' => $this->nicknameDisplayOptions(),
            'date_display_options'   => $this->dateDisplayOptions(),
            'short_date_separator_options' => $this->shortDateSeparatorOptions(),
            'photo_display_options'  => $this->photoDisplayOptions(),
            'show_person_actions_options' => $this->showPersonActionsOptions(),
            'show_xref_options'      => $this->showXrefOptions(),
            'text_alignment_options' => $this->textAlignmentOptions(),
            'card_vertical_alignment_options' => $this->cardVerticalAlignmentOptions(),
            'card_size_options'      => $this->cardSizeOptions(),
            'chart_background_mode_options' => $this->chartBackgroundModeOptions(),
            'chart_grid_lines_options' => $this->chartGridLinesOptions(),
            'font_size_options'      => $this->fontSizeOptions(),
            'male_card_background_options' => $this->cardBackgroundOptions(),
            'female_card_background_options' => $this->cardBackgroundOptions(),
            'unknown_card_background_options' => $this->cardBackgroundOptions(),
            'root_card_background_options' => $this->cardBackgroundOptions(),
            'border_colour_options'  => $this->borderColourOptions(),
            'border_thickness_options'=> $this->borderThicknessOptions(),
            'connector_colour_options'=> $this->connectorColourOptions(),
            'connector_thickness_options'=> $this->connectorThicknessOptions(),
            'developer_options'      => $this->booleanOptions(),
            'block_id'               => $block_id,
            'raw_settings'           => $raw_settings,
            'resolved_root_xref'     => $resolved_xref,
            'resolved_individual'    => $resolved_individual,
            'save_diagnostics'       => $this->loadSaveDiagnostics($block_id),
            'compatibility'          => $compatibility,
        ]);
    }

    public function saveBlockConfiguration(ServerRequestInterface $request, int $block_id): void
    {
        $tree           = Validator::attributes($request)->tree();
        $raw_settings   = $this->loadBlockSettings($block_id);
        $current        = $this->blockConfiguration($tree, $block_id, $raw_settings);
        $parsed_body    = $request->getParsedBody();
        $posted_settings = is_array($parsed_body) ? $parsed_body : [];

        if (($posted_settings['reset_defaults'] ?? null) === '1') {
            $settings = $this->blockConfiguration($tree, $block_id, []);
            $settings['chart_type'] = $current['chart_type'];
            $settings['root_xref'] = $current['root_xref'];

            foreach ($settings as $name => $value) {
                $this->setBlockSetting($block_id, $name, $value);
            }

            Registry::cache()->array()->forget('block-setting-' . $block_id);
            $this->clearSaveDiagnostics($block_id);

            return;
        }

        $posted_root_xref = Validator::parsedBody($request)->isXref()->string('root_xref', '');
        $fallback_root_xref = Validator::parsedBody($request)->isXref()->string('resolved_root_xref', $current['root_xref']);
        $root_xref = $posted_root_xref !== '' ? $posted_root_xref : $fallback_root_xref;

        $settings = [
            'chart_type'             => $this->normalizeEnumSetting($posted_settings, 'chart_type', array_keys($this->chartOptions()), self::DEFAULTS['chart_type']),
            'chart_heading'          => $this->normalizeEnumSetting($posted_settings, 'chart_heading', array_keys($this->chartHeadingOptions()), $current['chart_heading']),
            'root_xref'              => $root_xref,
            'ancestor_generations'   => $this->normalizeGenerationSetting($posted_settings, 'ancestor_generations', (int) $current['ancestor_generations'], 1, self::MAX_ANCESTOR_GENERATIONS),
            'descendant_generations' => $this->normalizeGenerationSetting($posted_settings, 'descendant_generations', (int) $current['descendant_generations'], 1, self::MAX_DESCENDANT_GENERATIONS),
            'include_spouses'        => $this->normalizeBooleanPostedSetting($posted_settings, 'include_spouses', $current['include_spouses']),
            'include_siblings'       => $this->normalizeBooleanPostedSetting($posted_settings, 'include_siblings', $current['include_siblings']),
            'person_box_mode'        => $this->normalizeEnumSetting($posted_settings, 'person_box_mode', array_keys($this->personBoxOptions()), $current['person_box_mode']),
            'name_display'           => $this->normalizeEnumSetting($posted_settings, 'name_display', array_keys($this->nameDisplayOptions()), $current['name_display']),
            'nickname_display'       => $this->normalizeEnumSetting($posted_settings, 'nickname_display', array_keys($this->nicknameDisplayOptions()), $current['nickname_display']),
            'date_display'           => $this->normalizeEnumSetting($posted_settings, 'date_display', array_keys($this->dateDisplayOptions()), $current['date_display']),
            'short_date_separator'   => $this->normalizeEnumSetting($posted_settings, 'short_date_separator', array_keys($this->shortDateSeparatorOptions()), $current['short_date_separator']),
            'photo_display'          => $this->normalizeEnumSetting($posted_settings, 'photo_display', array_keys($this->photoDisplayOptions()), $current['photo_display']),
            'show_person_actions'    => $this->normalizeEnumSetting($posted_settings, 'show_person_actions', array_keys($this->showPersonActionsOptions()), $current['show_person_actions']),
            'show_xref'              => $this->normalizeEnumSetting($posted_settings, 'show_xref', array_keys($this->showXrefOptions()), $current['show_xref']),
            'text_alignment'         => $this->normalizeEnumSetting($posted_settings, 'text_alignment', array_keys($this->textAlignmentOptions()), $current['text_alignment']),
            'card_vertical_alignment'=> $this->normalizeEnumSetting($posted_settings, 'card_vertical_alignment', array_keys($this->cardVerticalAlignmentOptions()), $current['card_vertical_alignment']),
            'card_size'              => $this->normalizeEnumSetting($posted_settings, 'card_size', array_keys($this->cardSizeOptions()), $current['card_size']),
            'chart_background_mode'  => $this->normalizeEnumSetting($posted_settings, 'chart_background_mode', array_keys($this->chartBackgroundModeOptions()), $current['chart_background_mode']),
            'chart_background_custom'=> $this->normalizeHexColorSetting($posted_settings, 'chart_background_custom'),
            'chart_grid_lines'       => $this->normalizeEnumSetting($posted_settings, 'chart_grid_lines', array_keys($this->chartGridLinesOptions()), $current['chart_grid_lines']),
            'font_size'              => $this->normalizeEnumSetting($posted_settings, 'font_size', array_keys($this->fontSizeOptions()), $current['font_size']),
            'male_card_background'   => $this->normalizeEnumSetting($posted_settings, 'male_card_background', array_keys($this->cardBackgroundOptions()), $current['male_card_background']),
            'male_card_background_custom' => $this->normalizeHexColorSetting($posted_settings, 'male_card_background_custom'),
            'female_card_background' => $this->normalizeEnumSetting($posted_settings, 'female_card_background', array_keys($this->cardBackgroundOptions()), $current['female_card_background']),
            'female_card_background_custom' => $this->normalizeHexColorSetting($posted_settings, 'female_card_background_custom'),
            'unknown_card_background'=> $this->normalizeEnumSetting($posted_settings, 'unknown_card_background', array_keys($this->cardBackgroundOptions()), $current['unknown_card_background']),
            'unknown_card_background_custom' => $this->normalizeHexColorSetting($posted_settings, 'unknown_card_background_custom'),
            'root_card_background'   => $this->normalizeEnumSetting($posted_settings, 'root_card_background', array_keys($this->cardBackgroundOptions()), $current['root_card_background']),
            'root_card_background_custom' => $this->normalizeHexColorSetting($posted_settings, 'root_card_background_custom'),
            'border_colour'          => $this->normalizeEnumSetting($posted_settings, 'border_colour', array_keys($this->borderColourOptions()), $current['border_colour']),
            'border_colour_custom'   => $this->normalizeHexColorSetting($posted_settings, 'border_colour_custom'),
            'border_thickness'       => $this->normalizeEnumSetting($posted_settings, 'border_thickness', array_keys($this->borderThicknessOptions()), $current['border_thickness']),
            'connector_colour'       => $this->normalizeEnumSetting($posted_settings, 'connector_colour', array_keys($this->connectorColourOptions()), $current['connector_colour']),
            'connector_colour_custom'=> $this->normalizeHexColorSetting($posted_settings, 'connector_colour_custom'),
            'connector_thickness'    => $this->normalizeEnumSetting($posted_settings, 'connector_thickness', array_keys($this->connectorThicknessOptions()), $current['connector_thickness']),
            'developer_mode'         => $this->normalizeBooleanPostedSetting($posted_settings, 'developer_mode', $current['developer_mode']),
        ];

        foreach ($settings as $name => $value) {
            $this->setBlockSetting($block_id, $name, $value);
        }

        Registry::cache()->array()->forget('block-setting-' . $block_id);

        $final_rows = $this->loadBlockSettings($block_id);
        $show_save_diagnostics = $settings['developer_mode'] === '1';

        if ($show_save_diagnostics) {
            $this->storeSaveDiagnostics($block_id, [
                'block_id'           => $block_id,
                'raw_post_payload'   => is_array($parsed_body) ? $parsed_body : [],
                'normalized_settings'=> $settings,
                'final_rows'         => $final_rows,
            ]);
        } else {
            $this->clearSaveDiagnostics($block_id);
        }
    }

    public function getAncestorsAction(ServerRequestInterface $request)
    {
        $tree     = Validator::attributes($request)->tree();
        $block_id = Validator::queryParams($request)->integer('block_id', 0);
        $xref     = Validator::queryParams($request)->isXref()->string('xref');
        $family   = Registry::familyFactory()->make($xref, $tree);
        $family   = Auth::checkFamilyAccess($family);
        $settings = $this->blockConfiguration($tree, $block_id);
        $settings['_block_id'] = (string) $block_id;
        $renderer = new WebtreesHourglassLayoutRenderer(new PersonBoxFormatter());
        $parents  = $renderer->buildParentsForExpansion($family, $settings);

        return response($this->renderTemplate('enhanced-hourglass-configurable-parents', [
            'parents' => $parents,
        ]));
    }

    /**
     * @param array<string,string>|null $saved_settings
     *
     * @return array<string,string>
     */
    private function blockConfiguration(Tree $tree, int $block_id, array|null $saved_settings = null): array
    {
        $saved_settings ??= $this->loadBlockSettings($block_id);
        $settings = [];

        foreach (self::DEFAULTS as $name => $default) {
            $fallback         = $name === 'root_xref' ? $this->defaultXref($tree) : $default;
            $settings[$name]  = $saved_settings[$name] ?? $fallback;
        }

        if ($settings['root_xref'] === '') {
            $settings['root_xref'] = $this->defaultXref($tree);
        }

        $has_new_chart_background = array_key_exists('chart_background_mode', $saved_settings ?? []);
        $has_new_chart_grid       = array_key_exists('chart_grid_lines', $saved_settings ?? []);
        $has_new_chart_custom     = array_key_exists('chart_background_custom', $saved_settings ?? []);
        $legacy_chart_paper       = $saved_settings['chart_paper_background'] ?? null;
        $legacy_chart_paper_custom = $saved_settings['chart_paper_background_custom'] ?? '';

        if (is_string($legacy_chart_paper) && (!$has_new_chart_background || !$has_new_chart_grid || !$has_new_chart_custom)) {
            switch ($legacy_chart_paper) {
                case 'subtle':
                    if (!$has_new_chart_background) {
                        $settings['chart_background_mode'] = self::DEFAULTS['chart_background_mode'];
                    }
                    if (!$has_new_chart_grid) {
                        $settings['chart_grid_lines'] = 'subtle';
                    }
                    break;

                case 'visible':
                    if (!$has_new_chart_background) {
                        $settings['chart_background_mode'] = self::DEFAULTS['chart_background_mode'];
                    }
                    if (!$has_new_chart_grid) {
                        $settings['chart_grid_lines'] = 'visible';
                    }
                    break;

                case 'custom':
                    if (!$has_new_chart_background) {
                        $settings['chart_background_mode'] = 'custom';
                    }
                    if (!$has_new_chart_grid) {
                        $settings['chart_grid_lines'] = 'subtle';
                    }
                    if (!$has_new_chart_custom) {
                        $settings['chart_background_custom'] = $legacy_chart_paper_custom;
                    }
                    break;

                case 'off':
                default:
                    if (!$has_new_chart_background) {
                        $settings['chart_background_mode'] = self::DEFAULTS['chart_background_mode'];
                    }
                    if (!$has_new_chart_grid) {
                        $settings['chart_grid_lines'] = 'off';
                    }
                    break;
            }
        }

        $settings['chart_type'] = match ($settings['chart_type']) {
            'enhanced_hourglass', 'enhanced_hourglass_configurable', 'enhanced_hourglass_webtrees_layout' => 'enhanced_hourglass',
            default => 'enhanced_hourglass',
        };

        $settings['ancestor_generations'] = $this->clampGenerationValue(
            (int) $settings['ancestor_generations'],
            1,
            self::MAX_ANCESTOR_GENERATIONS
        );
        $settings['descendant_generations'] = $this->clampGenerationValue(
            (int) $settings['descendant_generations'],
            1,
            self::MAX_DESCENDANT_GENERATIONS
        );

        $settings = $this->applyRequestGenerationOverrides($settings, $block_id);

        return $settings;
    }

    private function chartData(Individual $individual, array $settings): array
    {
        $chart_type = $settings['chart_type'];

        return match ($chart_type) {
            'descendants' => $this->descendantsChartData($individual, $settings),
            'hourglass'   => $this->hourglassChartData($individual, $settings),
            'enhanced_hourglass' => $this->enhancedHourglassConfigurableChartData($individual, $settings),
            default       => $this->pedigreeChartData($individual, $settings),
        };
    }

    private function pedigreeChartData(Individual $individual, array $settings): array
    {
        $module = $this->moduleService()->findByInterface(PedigreeChartModule::class)->first();

        if (!$module instanceof PedigreeChartModule) {
            return $this->missingChartData(I18N::translate('Pedigree'));
        }

        $parameters = [
            'generations' => (int) $settings['ancestor_generations'],
            'style'       => PedigreeChartModule::STYLE_RIGHT,
        ];
        $ajax_parameters = $parameters + ['ajax' => true];

        return [
            'title'       => $this->resolveBlockHeading($settings, 'pedigree', $individual),
            'summary'     => [
                I18N::translate('Chart type') . ': ' . I18N::translate('Pedigree'),
                I18N::translate('Ancestor generations') . ': ' . $settings['ancestor_generations'],
            ],
            'chart_url'   => $module->chartUrl($individual, $ajax_parameters),
            'full_chart'  => $module->chartUrl($individual, $parameters),
            'supported'   => $this->supportedLabels('pedigree'),
            'limitations' => $this->chartSpecificLimitations('pedigree'),
            'diagnostics' => $this->diagnosticsData($individual, $settings, $parameters, $module->chartUrl($individual, $ajax_parameters), $module->chartUrl($individual, $parameters)),
        ];
    }

    private function descendantsChartData(Individual $individual, array $settings): array
    {
        $module = $this->moduleService()->findByInterface(DescendancyChartModule::class)->first();

        if (!$module instanceof DescendancyChartModule) {
            return $this->missingChartData(I18N::translate('Descendants'));
        }

        $parameters = [
            'generations' => (int) $settings['descendant_generations'],
            'style'       => DescendancyChartModule::CHART_STYLE_TREE,
        ];
        $ajax_parameters = $parameters + ['ajax' => true];

        return [
            'title'       => $this->resolveBlockHeading($settings, 'descendants', $individual),
            'summary'     => [
                I18N::translate('Chart type') . ': ' . I18N::translate('Descendants'),
                I18N::translate('Descendant generations') . ': ' . $settings['descendant_generations'],
            ],
            'chart_url'   => $module->chartUrl($individual, $ajax_parameters),
            'full_chart'  => $module->chartUrl($individual, $parameters),
            'supported'   => $this->supportedLabels('descendants'),
            'limitations' => $this->chartSpecificLimitations('descendants'),
            'diagnostics' => $this->diagnosticsData($individual, $settings, $parameters, $module->chartUrl($individual, $ajax_parameters), $module->chartUrl($individual, $parameters)),
        ];
    }

    private function hourglassChartData(Individual $individual, array $settings): array
    {
        $module = $this->moduleService()->findByInterface(HourglassChartModule::class)->first();

        if (!$module instanceof HourglassChartModule) {
            return $this->missingChartData(I18N::translate('Hourglass chart'));
        }

        $parameters = [
            'generations' => (int) $settings['ancestor_generations'],
            'spouses'     => $settings['include_spouses'] === '1',
        ];
        $ajax_parameters = $parameters + ['ajax' => true];

        return [
            'title'       => $this->resolveBlockHeading($settings, 'hourglass', $individual),
            'summary'     => [
                I18N::translate('Chart type') . ': ' . I18N::translate('Hourglass chart'),
                I18N::translate('Shared generations') . ': ' . $settings['ancestor_generations'],
                I18N::translate('Include spouses') . ': ' . ($settings['include_spouses'] === '1' ? I18N::translate('Yes') : I18N::translate('No')),
            ],
            'chart_url'   => $module->chartUrl($individual, $ajax_parameters),
            'full_chart'  => $module->chartUrl($individual, $parameters),
            'supported'   => $this->supportedLabels('hourglass'),
            'limitations' => $this->chartSpecificLimitations('hourglass'),
            'diagnostics' => $this->diagnosticsData($individual, $settings, $parameters, $module->chartUrl($individual, $ajax_parameters), $module->chartUrl($individual, $parameters)),
        ];
    }

    private function enhancedHourglassChartData(Individual $individual, array $settings): array
    {
        $renderer   = new EnhancedHourglassRenderer(new PersonBoxFormatter());
        $chart      = $renderer->render($individual, $settings);
        $custom_html = $this->renderTemplate('enhanced-hourglass', [
            'chart' => $chart,
        ]);

        $parameters = [
            'root_xref'               => $individual->xref(),
            'ancestor_generations'    => (int) $settings['ancestor_generations'],
            'descendant_generations'  => (int) $settings['descendant_generations'],
            'include_spouses'         => $settings['include_spouses'] === '1',
            'person_box_mode'         => $settings['person_box_mode'],
            'name_display'            => $settings['name_display'],
            'date_display'            => $settings['date_display'],
            'photo_display'           => $settings['photo_display'],
        ];

        return [
            'title'       => $this->resolveBlockHeading($settings, 'enhanced_hourglass', $individual),
            'summary'     => [
                I18N::translate('Chart type') . ': ' . I18N::translate('Enhanced Hourglass'),
                I18N::translate('Ancestor generations') . ': ' . $settings['ancestor_generations'],
                I18N::translate('Descendant generations') . ': ' . $settings['descendant_generations'],
                I18N::translate('Include spouses') . ': ' . ($settings['include_spouses'] === '1' ? I18N::translate('Yes') : I18N::translate('No')),
            ],
            'chart_url'   => '',
            'full_chart'  => '',
            'custom_html' => $custom_html,
            'supported'   => $this->supportedLabels('enhanced_hourglass'),
            'limitations' => $this->chartSpecificLimitations('enhanced_hourglass'),
            'diagnostics' => [
                'saved_root_xref_raw'      => $settings['root_xref'],
                'resolved_root_xref'       => $settings['root_xref'],
                'resolved_individual_xref' => $individual->xref(),
                'resolved_individual_name' => NameText::fromHtml($individual->fullName()),
                'chart_type'               => $settings['chart_type'],
                'saved_settings'           => $settings,
                'chart_parameters'         => $parameters,
                'chart_url'                => '',
                'full_chart_url'           => '',
                'parameter_map'            => $this->parameterMap($settings['chart_type']),
                'rendered_individuals'     => $chart['stats']['individual_xrefs'],
                'rendered_families'        => $chart['stats']['family_xrefs'],
                'family_unit_count'        => $chart['stats']['family_unit_count'],
                'connector_count'          => $chart['stats']['connector_count'],
                'visual_card_count'        => $chart['stats']['visual_card_count'],
                'duplicate_visual_cards'   => $chart['stats']['duplicate_visual_cards'],
                'root_visual_card_count'   => $chart['stats']['root_visual_card_count'],
                'root_appears_once_visually' => $chart['stats']['root_appears_once_visually'],
                'private_or_unavailable_skipped' => $chart['stats']['private_or_unavailable_skipped'],
                'loops_avoided'            => $chart['stats']['loops_avoided'],
                'duplicates_avoided'       => $chart['stats']['duplicates_avoided'],
            ],
        ];
    }

    private function enhancedHourglassWebtreesLayoutChartData(Individual $individual, array $settings): array
    {
        $module = $this->moduleService()->findByInterface(HourglassChartModule::class)->first();

        if (!$module instanceof HourglassChartModule) {
            return $this->missingChartData(I18N::translate('Hourglass chart'));
        }

        $parameters = [
            'generations' => (int) $settings['ancestor_generations'],
            'spouses'     => $settings['include_spouses'] === '1',
        ];
        $ajax_parameters = $parameters + ['ajax' => true];

        return [
            'title'       => I18N::translate('Enhanced Hourglass — webtrees layout'),
            'summary'     => [
                I18N::translate('Chart type') . ': ' . I18N::translate('Enhanced Hourglass — webtrees layout'),
                I18N::translate('Shared generations') . ': ' . $settings['ancestor_generations'],
                I18N::translate('Include spouses') . ': ' . ($settings['include_spouses'] === '1' ? I18N::translate('Yes') : I18N::translate('No')),
            ],
            'chart_url'   => $module->chartUrl($individual, $ajax_parameters),
            'full_chart'  => $module->chartUrl($individual, $parameters),
            'supported'   => $this->supportedLabels('enhanced_hourglass_webtrees_layout'),
            'limitations' => $this->chartSpecificLimitations('enhanced_hourglass_webtrees_layout'),
            'diagnostics' => $this->diagnosticsData($individual, $settings, $parameters, $module->chartUrl($individual, $ajax_parameters), $module->chartUrl($individual, $parameters)),
        ];
    }

    private function enhancedHourglassConfigurableChartData(Individual $individual, array $settings): array
    {
        $settings['_block_id'] = (string) ($settings['_block_id'] ?? '0');
        $render_settings = $settings;
        $render_settings['include_siblings'] = '0';
        $render_settings['_ancestor_generation_cap'] = (string) self::MAX_ANCESTOR_GENERATIONS;
        $render_settings['_descendant_generation_cap'] = (string) self::MAX_DESCENDANT_GENERATIONS;
        $renderer    = new WebtreesHourglassLayoutRenderer(new PersonBoxFormatter());
        $chart       = $renderer->render($individual, $render_settings);
        $chart['style'] = $this->configurableStyleConfiguration($settings);
        $chart['chart_background_mode'] = $settings['chart_background_mode'] ?? self::DEFAULTS['chart_background_mode'];
        $chart['chart_grid_lines'] = $settings['chart_grid_lines'] ?? self::DEFAULTS['chart_grid_lines'];
        $chart['developer_mode'] = $settings['developer_mode'] === '1';
        $chart['generation_override_links'] = [
            'request_uri'                => $this->branchControlRequestUri(),
            'ancestor_branch_query_key'  => $this->branchExpansionQueryKey((int) $settings['_block_id'], 'ancestor'),
            'descendant_branch_query_key'=> $this->branchExpansionQueryKey((int) $settings['_block_id'], 'descendant'),
            'ancestor_expanded_xrefs'    => $settings['_expanded_ancestor_xrefs'] ?? [],
            'descendant_expanded_xrefs'  => $settings['_expanded_descendant_xrefs'] ?? [],
        ];
        $custom_html = $this->renderTemplate('enhanced-hourglass-configurable', [
            'chart' => $chart,
        ]);

        $parameters = [
            'root_xref'       => $individual->xref(),
            'ancestor_generations' => (int) $settings['ancestor_generations'],
            'descendant_generations' => (int) $settings['descendant_generations'],
            'include_spouses' => $settings['include_spouses'] === '1',
            'include_siblings'=> false,
            'person_box_mode' => $settings['person_box_mode'],
            'name_display'    => $settings['name_display'],
            'date_display'    => $settings['date_display'],
            'photo_display'   => $settings['photo_display'],
            'show_person_actions' => $settings['show_person_actions'],
            'show_xref'       => $settings['show_xref'],
            'text_alignment'  => $settings['text_alignment'],
            'card_vertical_alignment' => $settings['card_vertical_alignment'],
            'card_size'       => $settings['card_size'],
            'font_size'       => $settings['font_size'],
            'male_card_background' => $settings['male_card_background'],
            'female_card_background' => $settings['female_card_background'],
            'unknown_card_background' => $settings['unknown_card_background'],
            'root_card_background' => $settings['root_card_background'],
            'border_colour'   => $settings['border_colour'],
            'border_thickness'=> $settings['border_thickness'],
            'connector_colour'=> $settings['connector_colour'],
            'connector_thickness' => $settings['connector_thickness'],
        ];

        return [
            'title'       => $this->resolveBlockHeading($settings, 'enhanced_hourglass', $individual),
            'summary'     => [
                I18N::translate('Chart type') . ': ' . I18N::translate('Enhanced Hourglass'),
                I18N::translate('Ancestor generations') . ': ' . $settings['ancestor_generations'],
                I18N::translate('Descendant generations') . ': ' . $settings['descendant_generations'],
                I18N::translate('Include spouses') . ': ' . ($settings['include_spouses'] === '1' ? I18N::translate('Yes') : I18N::translate('No')),
            ],
            'chart_url'   => '',
            'full_chart'  => '',
            'custom_html' => $custom_html,
            'supported'   => $this->supportedLabels('enhanced_hourglass'),
            'limitations' => $this->chartSpecificLimitations('enhanced_hourglass'),
            'diagnostics' => [
                'saved_root_xref_raw'            => $settings['root_xref'],
                'resolved_root_xref'             => $settings['root_xref'],
                'resolved_individual_xref'       => $individual->xref(),
                'resolved_individual_name'       => NameText::fromHtml($individual->fullName()),
                'chart_type'                     => $settings['chart_type'],
                'saved_settings'                 => $settings,
                'chart_parameters'               => $parameters,
                'chart_url'                      => '',
                'full_chart_url'                 => '',
                'parameter_map'                  => $this->parameterMap($settings['chart_type']),
                'renderer_path'                  => 'module-side Enhanced Hourglass renderer',
                'delegated_to_builtin_route'     => false,
                'built_in_baseline'              => $chart['baseline_sources'],
                'style_variables'                => $chart['style']['variables'],
                'resolved_background_modes'      => $chart['style']['background_modes'],
                'wrapper_style_attr'             => $chart['style']['style_attr'],
                'wrapper_class_names'            => $chart['style']['wrapper_classes'],
                'card_class_names'               => $this->configurableCardClassNames($chart),
                'connector_class_names'          => $this->configurableConnectorClassNames(),
                'action_menu_overlay_mode'       => 'portal',
                'action_menu_overlay_class'      => 'ec-person-actions-overlay',
                'old_in_card_menu_disabled'      => true,
                'custom_styling_active'          => $chart['style']['custom_styling_active'],
                'root_card_category_classes'     => $this->configurableRootCardCategoryClasses($chart),
                'rendered_individuals'           => $chart['stats']['individual_xrefs'],
                'rendered_families'              => $chart['stats']['family_xrefs'],
                'sibling_xrefs_included'         => $chart['stats']['sibling_xrefs'],
                'sibling_count'                  => $chart['stats']['sibling_count'],
                'sibling_parent_family_xrefs'    => $chart['stats']['sibling_parent_family_xrefs'],
                'sibling_reason'                 => $chart['stats']['sibling_reason'],
                'single_parent_families'         => $chart['stats']['single_parent_families'],
                'descendants_rendered_count'     => $chart['stats']['descendant_card_count'],
                'descendants_rendered_depth'     => $chart['stats']['descendant_max_depth'],
                'root_family_count'              => $chart['stats']['root_family_count'],
                'visual_card_count'              => $chart['stats']['visual_card_count'],
                'duplicate_visual_cards'         => $chart['stats']['duplicate_visual_cards'],
                'root_visual_card_count'         => $chart['stats']['root_visual_card_count'],
                'root_appears_once_visually'     => $chart['stats']['root_appears_once_visually'],
                'private_or_unavailable_skipped' => $chart['stats']['private_or_unavailable_skipped'],
                'duplicates_avoided'             => $chart['stats']['duplicates_avoided'],
            ],
        ];
    }

    /**
     * @param array<string,string> $settings
     *
     * @return array<string,string>
     */
    private function applyRequestGenerationOverrides(array $settings, int $block_id): array
    {
        $ancestor_key = $this->generationOverrideQueryKey($block_id, 'ancestor_generations');
        $descendant_key = $this->generationOverrideQueryKey($block_id, 'descendant_generations');

        if (isset($_GET[$ancestor_key]) && is_string($_GET[$ancestor_key])) {
            $settings['ancestor_generations'] = $this->normalizeGenerationSetting(
                [$ancestor_key => $_GET[$ancestor_key]],
                $ancestor_key,
                (int) $settings['ancestor_generations'],
                1,
                self::MAX_ANCESTOR_GENERATIONS
            );
        }

        if (isset($_GET[$descendant_key]) && is_string($_GET[$descendant_key])) {
            $settings['descendant_generations'] = $this->normalizeGenerationSetting(
                [$descendant_key => $_GET[$descendant_key]],
                $descendant_key,
                (int) $settings['descendant_generations'],
                1,
                self::MAX_DESCENDANT_GENERATIONS
            );
        }

        $settings['_expanded_ancestor_xrefs'] = $this->requestExpansionXrefs($block_id, 'ancestor');
        $settings['_expanded_descendant_xrefs'] = $this->requestExpansionXrefs($block_id, 'descendant');

        return $settings;
    }

    private function generationOverrideQueryKey(int $block_id, string $setting): string
    {
        return 'ec_block_' . $block_id . '_' . $setting;
    }

    private function branchExpansionQueryKey(int $block_id, string $side): string
    {
        return 'ec_block_' . $block_id . '_' . $side . '_branch';
    }

    private function branchControlRequestUri(): string
    {
        $request_uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '';

        if (str_contains($request_uri, '/tree-page-block')) {
            $referer = is_string($_SERVER['HTTP_REFERER'] ?? null) ? $_SERVER['HTTP_REFERER'] : '';

            if ($referer !== '') {
                return $referer;
            }
        }

        return $request_uri;
    }

    /**
     * @return array<int,string>
     */
    private function requestExpansionXrefs(int $block_id, string $side): array
    {
        $key = $this->branchExpansionQueryKey($block_id, $side);
        $raw = $_GET[$key] ?? null;

        if (!is_string($raw) || $raw === '') {
            return [];
        }

        $parts = array_filter(array_map('trim', explode(',', $raw)), static fn (string $xref): bool => $xref !== '');

        return array_values(array_unique($parts));
    }

    /**
     * @param array<string,string> $settings
     */
    private function generationOverrideUrl(array $settings, string $setting, int $minimum): string
    {
        $block_id = (int) ($settings['_block_id'] ?? 0);
        $request_uri = $_SERVER['REQUEST_URI'] ?? '';
        $maximum = $setting === 'ancestor_generations'
            ? self::MAX_ANCESTOR_GENERATIONS
            : self::MAX_DESCENDANT_GENERATIONS;

        if ($block_id <= 0 || !is_string($request_uri) || $request_uri === '') {
            return '';
        }

        if ((int) ($settings[$setting] ?? $minimum) >= $maximum) {
            return '';
        }

        $parts = parse_url($request_uri);
        $path = is_string($parts['path'] ?? null) ? $parts['path'] : '';

        if ($path === '') {
            return '';
        }

        $query = [];
        if (is_string($parts['query'] ?? null) && $parts['query'] !== '') {
            parse_str($parts['query'], $query);
        }

        $query[$this->generationOverrideQueryKey($block_id, $setting)] = (string) min(
            $maximum,
            ((int) ($settings[$setting] ?? $minimum)) + 1
        );

        $url = $path;
        $query_string = http_build_query($query);
        if ($query_string !== '') {
            $url .= '?' . $query_string;
        }

        if (is_string($parts['fragment'] ?? null) && $parts['fragment'] !== '') {
            $url .= '#' . $parts['fragment'];
        }

        return $url;
    }

    private function missingChartData(string $chart_name): array
    {
        return [
            'title'       => $this->title(),
            'summary'     => [],
            'chart_url'   => '',
            'full_chart'  => '',
            'supported'   => [],
            'limitations' => [
                I18N::translate('The module "%s" is disabled.', $chart_name),
            ],
        ];
    }

    /**
     * @param array<string,string> $settings
     */
    private function missingRootChartData(array $settings, string $saved_root_xref, int $block_id): array
    {
        return [
            'title'       => $this->title(),
            'summary'     => [],
            'chart_url'   => '',
            'full_chart'  => '',
            'supported'   => [],
            'limitations' => [
                I18N::translate('You must select an individual in the block preferences.'),
            ],
            'diagnostics' => [
                'block_id'                 => $block_id,
                'saved_root_xref_raw'      => $saved_root_xref,
                'resolved_root_xref'       => $settings['root_xref'],
                'resolved_individual_xref' => '',
                'resolved_individual_name' => '',
                'chart_type'               => $settings['chart_type'],
                'saved_settings'           => $settings,
                'chart_parameters'         => [],
                'chart_url'                => '',
                'full_chart_url'           => '',
                'parameter_map'            => $this->parameterMap($settings['chart_type']),
            ],
        ];
    }

    /**
     * @param array<string,mixed> $compatibility
     * @param array<string,string> $settings
     *
     * @return array<string,mixed>
     */
    private function compatibilityChartData(array $compatibility, array $settings, string $saved_root_xref, int $block_id): array
    {
        return [
            'title'       => $this->title(),
            'summary'     => [],
            'chart_url'   => '',
            'full_chart'  => '',
            'supported'   => [],
            'limitations' => $compatibility['show_warning']
                ? [$compatibility['message']]
                : [I18N::translate('This chart block is temporarily unavailable until the site administrator re-tests the module against the current webtrees version.')],
            'diagnostics' => [
                'block_id'                 => $block_id,
                'saved_root_xref_raw'      => $saved_root_xref,
                'resolved_root_xref'       => $settings['root_xref'],
                'resolved_individual_xref' => '',
                'resolved_individual_name' => '',
                'chart_type'               => $settings['chart_type'],
                'saved_settings'           => $settings,
                'chart_parameters'         => [],
                'chart_url'                => '',
                'full_chart_url'           => '',
                'parameter_map'            => $this->parameterMap($settings['chart_type']),
                'save_diagnostics'         => null,
            ],
        ];
    }

    private function defaultXref(Tree $tree): string
    {
        return $tree->getPreference('PEDIGREE_ROOT_ID');
    }

    private function chartOptions(): array
    {
        return [
            'enhanced_hourglass'  => I18N::translate('Enhanced Hourglass'),
        ];
    }

    private function chartHeadingOptions(): array
    {
        return [
            'none'                 => I18N::translate('None'),
            'chart_name'           => I18N::translate('Chart name'),
            'chart_name_and_root'  => I18N::translate('Chart name and root person'),
        ];
    }

    private function resolveBlockHeading(array $settings, string $chart_type, Individual $individual): string
    {
        $heading_mode = $settings['chart_heading'] ?? self::DEFAULTS['chart_heading'];
        $chart_name   = $this->publicChartName($chart_type);

        return match ($heading_mode) {
            'none'                => '',
            // webtrees modules/block-template outputs the title as HTML.
            'chart_name_and_root' => e(I18N::translate('%s for %s', $chart_name, NameText::fromHtml($individual->fullName()))),
            default               => $chart_name,
        };
    }

    private function publicChartName(string $chart_type): string
    {
        return match ($chart_type) {
            'pedigree'           => I18N::translate('Pedigree chart'),
            'descendants'        => I18N::translate('Descendants chart'),
            'hourglass', 'enhanced_hourglass' => I18N::translate('Hourglass chart'),
            default              => I18N::translate('Chart'),
        };
    }

    private function numberOptions(int $min, int $max): array
    {
        $options = [];

        for ($i = $min; $i <= $max; ++$i) {
            $options[(string) $i] = (string) $i;
        }

        return $options;
    }

    private function booleanOptions(): array
    {
        return [
            '0' => I18N::translate('No'),
            '1' => I18N::translate('Yes'),
        ];
    }

    private function personBoxOptions(): array
    {
        return [
            'compact'  => I18N::translate('compact'),
            'standard' => I18N::translate('standard'),
            'detailed' => I18N::translate('detailed'),
        ];
    }

    private function nameDisplayOptions(): array
    {
        return [
            'full_name'             => I18N::translate('Full display name'),
            'given_surname'         => I18N::translate('Given names + surname only'),
            'preferred_surname'     => I18N::translate('Nickname + surname'),
            'initials_surname'      => I18N::translate('Initials + surname'),
            'surname_first'         => I18N::translate('Surname first'),
        ];
    }

    private function nicknameDisplayOptions(): array
    {
        return [
            'webtrees_default' => I18N::translate('Use webtrees default'),
            'quoted'           => I18N::translate('Show nicknames in quotation marks'),
        ];
    }

    private function dateDisplayOptions(): array
    {
        return [
            'none'            => I18N::translate('none'),
            'years_only'      => I18N::translate('Years only'),
            'short_dates'     => I18N::translate('Short dates'),
            'full_dates'      => I18N::translate('Full dates'),
            'lifespan_range'  => I18N::translate('Lifespan range'),
        ];
    }

    private function shortDateSeparatorOptions(): array
    {
        return [
            'slash'  => I18N::translate('Slash (/)'),
            'hyphen' => I18N::translate('Hyphen (-)'),
        ];
    }

    private function photoDisplayOptions(): array
    {
        return [
            'none'                        => I18N::translate('none'),
            'thumbnail'                   => I18N::translate('Thumbnail where available'),
            'thumbnail_with_placeholders' => I18N::translate('Thumbnails and placeholders'),
        ];
    }

    private function showPersonActionsOptions(): array
    {
        return [
            'none'                 => I18N::translate('None'),
            'chart_menu'           => I18N::translate('Chart/actions menu'),
            'open_individual_only' => I18N::translate('Open individual only'),
        ];
    }

    private function showXrefOptions(): array
    {
        return [
            'never'  => I18N::translate('Never'),
            'admins' => I18N::translate('Admins/managers only'),
            'always' => I18N::translate('Always'),
        ];
    }

    private function textAlignmentOptions(): array
    {
        return [
            'theme_default' => I18N::translate('Theme default'),
            'left'          => I18N::translate('Left'),
            'center'        => I18N::translate('Center'),
        ];
    }

    private function cardVerticalAlignmentOptions(): array
    {
        return [
            'theme_default' => I18N::translate('Theme default'),
            'top'           => I18N::translate('Top'),
            'center'        => I18N::translate('Center'),
        ];
    }

    private function cardSizeOptions(): array
    {
        return [
            'compact' => I18N::translate('Compact'),
            'normal'  => I18N::translate('Normal'),
            'wide'    => I18N::translate('Wide'),
        ];
    }

    private function fontSizeOptions(): array
    {
        return [
            'theme_default' => I18N::translate('Theme default'),
            'small'         => I18N::translate('Small'),
            'normal'        => I18N::translate('Normal'),
            'large'         => I18N::translate('Large'),
        ];
    }

    private function chartBackgroundModeOptions(): array
    {
        return [
            'default' => I18N::translate('Default'),
            'custom'  => I18N::translate('Custom'),
        ];
    }

    private function chartGridLinesOptions(): array
    {
        return [
            'off'     => I18N::translate('Off'),
            'subtle'  => I18N::translate('Subtle'),
            'visible' => I18N::translate('Visible'),
        ];
    }

    private function cardBackgroundOptions(): array
    {
        return [
            'theme_default' => I18N::translate('Theme default'),
            'subtle'        => I18N::translate('Subtle'),
            'white'         => I18N::translate('White'),
            'custom'        => I18N::translate('Custom'),
        ];
    }

    private function borderColourOptions(): array
    {
        return [
            'theme_default' => I18N::translate('Theme default'),
            'subtle'        => I18N::translate('Subtle'),
            'custom'        => I18N::translate('Custom'),
        ];
    }

    private function borderThicknessOptions(): array
    {
        return [
            'theme_default' => I18N::translate('Theme default'),
            'thin'          => I18N::translate('Thin'),
            'normal'        => I18N::translate('Normal'),
            'thick'         => I18N::translate('Thick'),
        ];
    }

    private function connectorColourOptions(): array
    {
        return [
            'theme_default' => I18N::translate('Theme default'),
            'subtle'        => I18N::translate('Subtle'),
            'custom'        => I18N::translate('Custom'),
        ];
    }

    private function connectorThicknessOptions(): array
    {
        return [
            'theme_default' => I18N::translate('Theme default'),
            'thin'          => I18N::translate('Thin'),
            'normal'        => I18N::translate('Normal'),
            'thick'         => I18N::translate('Thick'),
        ];
    }

    private function supportMatrix(): array
    {
        return [
            'pedigree' => [
                'root_xref',
                'ancestor_generations',
                'developer_mode',
            ],
            'descendants' => [
                'root_xref',
                'descendant_generations',
                'developer_mode',
            ],
            'hourglass' => [
                'root_xref',
                'ancestor_generations',
                'include_spouses',
                'developer_mode',
            ],
            'enhanced_hourglass' => [
                'root_xref',
                'ancestor_generations',
                'descendant_generations',
                'include_spouses',
                'person_box_mode',
                'name_display',
                'nickname_display',
                'date_display',
                'short_date_separator',
                'photo_display',
                'show_person_actions',
                'show_xref',
                'text_alignment',
                'card_vertical_alignment',
                'card_size',
                'chart_background_mode',
                'chart_background_custom',
                'chart_grid_lines',
                'font_size',
                'male_card_background',
                'male_card_background_custom',
                'female_card_background',
                'female_card_background_custom',
                'unknown_card_background',
                'unknown_card_background_custom',
                'root_card_background',
                'root_card_background_custom',
                'border_colour',
                'border_colour_custom',
                'border_thickness',
                'connector_colour',
                'connector_colour_custom',
                'connector_thickness',
                'developer_mode',
            ],
        ];
    }

    private function supportedLabels(string $chart_type): array
    {
        return array_map(
            fn (string $field): string => $field === 'root_xref'
                ? I18N::translate('Root individual')
                : I18N::translate(self::FIELD_LABELS[$field]),
            $this->supportMatrix()[$chart_type]
        );
    }

    private function supportNotes(): array
    {
        return [
            'pedigree' => [
                I18N::translate('Version 1 uses the built-in Pedigree chart with its existing person boxes.'),
                I18N::translate('This block uses the built-in webtrees chart renderer and therefore uses that chart\'s own person-box formatting.'),
                I18N::translate('Sibling inclusion, name formatting, date formatting, person-box mode, and photo options are documented but not applied by the built-in Pedigree chart.'),
            ],
            'descendants' => [
                I18N::translate('Version 1 uses the built-in Descendants tree layout.'),
                I18N::translate('This block uses the built-in webtrees chart renderer and therefore uses that chart\'s own person-box formatting.'),
                I18N::translate('Spouse inclusion, sibling inclusion, name formatting, date formatting, person-box mode, and photo options are not configurable through the built-in Descendants tree renderer.'),
            ],
            'hourglass' => [
                I18N::translate('The built-in Hourglass chart supports one shared generation count for both ancestors and descendants.'),
                I18N::translate('Version 1 uses the "Ancestor generations" setting as that shared count.'),
                I18N::translate('This block uses the built-in webtrees chart renderer and therefore uses that chart\'s own person-box formatting.'),
                I18N::translate('Sibling inclusion, name formatting, date formatting, person-box mode, and photo options are documented but not applied by the built-in Hourglass chart.'),
            ],
            'enhanced_hourglass' => [
                I18N::translate('Enhanced Hourglass is rendered module-side using a forked webtrees 2.2.6 Hourglass template subset so relationship layout stays close to the built-in chart while person-box formatting is controlled by this module.'),
                I18N::translate('It supports separate ancestor and descendant generation settings, a spouse toggle, module person-box formatting, per-person chart actions, XREF visibility rules, and validated style settings for card text, size, background, borders, connectors, and chart surface options.'),
                I18N::translate('Card background styling can be set separately for male, female, unknown/other, and root person cards, while still allowing theme-default fallback for each category.'),
                I18N::translate('Sibling display is deferred for the coordinate-grid Hourglass layout.'),
                I18N::translate('The built-in magnifying-glass fact popup is not reproduced yet. The configurable cards currently restore the chart/actions menu first.'),
            ],
        ];
    }

    private function chartSpecificLimitations(string $chart_type): array
    {
        return $this->supportNotes()[$chart_type];
    }

    private function ignoredConfiguredOptions(array $settings): array
    {
        $supported = $this->supportMatrix()[$settings['chart_type']];
        $ignored   = [];

        foreach (self::DEFAULTS as $field => $default) {
            if ($field === 'chart_type' || $field === 'root_xref' || in_array($field, $supported, true)) {
                continue;
            }

            if ($settings[$field] !== $default) {
                $ignored[] = I18N::translate(self::FIELD_LABELS[$field]);
            }
        }

        if ($settings['chart_type'] === 'hourglass' && $settings['descendant_generations'] !== self::DEFAULTS['descendant_generations']) {
            $ignored[] = I18N::translate('Descendant generations');
        }

        return $ignored;
    }

    private function normalizeBooleanSetting(string $value): string
    {
        return $value === '1' ? '1' : '0';
    }

    /**
     * @param array<string,mixed> $posted_settings
     * @param array<int,string> $allowed_values
     */
    private function normalizeEnumSetting(array $posted_settings, string $key, array $allowed_values, string $default): string
    {
        $value = $posted_settings[$key] ?? null;

        if (!is_string($value)) {
            return $default;
        }

        return in_array($value, $allowed_values, true) ? $value : $default;
    }

    /**
     * @param array<string,mixed> $posted_settings
     */
    private function normalizeGenerationSetting(array $posted_settings, string $key, int $default, int $minimum = 2, int $maximum = 12): string
    {
        $value = $posted_settings[$key] ?? null;

        if (!is_string($value) || preg_match('/^-?\d+$/', $value) !== 1) {
            return $this->clampGenerationValue($default, $minimum, $maximum);
        }

        return $this->clampGenerationValue((int) $value, $minimum, $maximum);
    }

    private function clampGenerationValue(int $value, int $minimum, int $maximum): string
    {
        return (string) max($minimum, min($maximum, $value));
    }

    /**
     * @param array<string,mixed> $posted_settings
     */
    private function normalizeBooleanPostedSetting(array $posted_settings, string $key, string $default): string
    {
        $value = $posted_settings[$key] ?? null;

        if (!is_string($value)) {
            return $default;
        }

        return $this->normalizeBooleanSetting($value);
    }

    /**
     * @param array<string,mixed> $posted_settings
     */
    private function normalizeHexColorSetting(array $posted_settings, string $key): string
    {
        $value = $posted_settings[$key] ?? null;

        if (!is_string($value)) {
            return '';
        }

        $value = trim($value);

        return preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value) === 1 ? strtolower($value) : '';
    }

    /**
     * @return array{supported:bool,show_warning:bool,message:string,current_version:string,tested_version:string,supported_series:string}
     */
    private function compatibilityState(Tree $tree): array
    {
        $current_version = Webtrees::VERSION;
        $supported       = preg_match('/^2\.2\.\d+$/', $current_version) === 1;
        $show_warning    = Auth::isAdmin() || Auth::isManager($tree);

        return [
            'supported'        => $supported,
            'show_warning'     => $show_warning,
            'message'          => I18N::translate(
                'Enhanced Charts %1$s was tested with webtrees %2$s and is intended for the %3$s series. The current webtrees version is %4$s. Re-test this module before relying on it with this webtrees version.',
                self::VERSION,
                self::TESTED_WEBTREES_VERSION,
                self::SUPPORTED_WEBTREES_SERIES,
                $current_version
            ),
            'current_version'  => $current_version,
            'tested_version'   => self::TESTED_WEBTREES_VERSION,
            'supported_series' => self::SUPPORTED_WEBTREES_SERIES,
        ];
    }

    /**
     * @return array<string,string>
     */
    private function loadBlockSettings(int $block_id): array
    {
        /** @var array<string,string> $settings */
        $settings = DB::table('block_setting')
            ->where('block_id', '=', $block_id)
            ->pluck('setting_value', 'setting_name')
            ->all();

        return $settings;
    }

    private function showDiagnostics(array $settings): bool
    {
        return $settings['developer_mode'] === '1';
    }

    /**
     * @param array<string,string> $settings
     * @param array<string,bool|int|string> $parameters
     *
     * @return array<string,mixed>
     */
    private function diagnosticsData(Individual $individual, array $settings, array $parameters, string $chart_url, string $full_chart): array
    {
        return [
            'saved_root_xref_raw'      => $settings['root_xref'],
            'resolved_root_xref'       => $settings['root_xref'],
            'resolved_individual_xref' => $individual->xref(),
            'resolved_individual_name' => NameText::fromHtml($individual->fullName()),
            'chart_type'               => $settings['chart_type'],
            'saved_settings'           => $settings,
            'chart_parameters'         => $parameters,
            'chart_url'                => $chart_url,
            'full_chart_url'           => $full_chart,
            'parameter_map'            => $this->parameterMap($settings['chart_type']),
            'renderer_path'            => 'built-in chart route',
            'delegated_to_builtin_route' => true,
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    private function loadSaveDiagnostics(int $block_id): array|null
    {
        if ($block_id <= 0) {
            return null;
        }

        $value = Session::get($this->saveDiagnosticsKey($block_id));

        return is_array($value) ? $value : null;
    }

    /**
     * @param array<string,mixed> $diagnostics
     */
    private function storeSaveDiagnostics(int $block_id, array $diagnostics): void
    {
        Session::put($this->saveDiagnosticsKey($block_id), $diagnostics);
        Session::put('enhanced_charts_last_block_id', $block_id);
    }

    private function clearSaveDiagnostics(int $block_id): void
    {
        Session::forget($this->saveDiagnosticsKey($block_id));
    }

    private function saveDiagnosticsKey(int $block_id): string
    {
        return 'enhanced_charts_save_diagnostics_' . $block_id;
    }

    /**
     * @return array<int,string>
     */
    private function parameterMap(string $chart_type): array
    {
        return match ($chart_type) {
            'descendants' => [
                'root_xref -> route xref',
                'descendant_generations -> route generations',
                'tree layout -> route style=tree',
                'embedded block -> query ajax=1',
            ],
            'hourglass' => [
                'root_xref -> route xref',
                'ancestor_generations -> route generations',
                'include_spouses -> route spouses',
                'embedded block -> query ajax=1',
            ],
            'enhanced_hourglass' => [
                'root_xref -> module-side Hourglass root individual',
                'ancestor_generations -> module-side ancestor depth above root',
                'descendant_generations -> module-side descendant depth below root',
                'include_spouses -> module-side spouse stacks matching built-in Hourglass semantics',
                'include_siblings -> root siblings from root parent-family relationships',
                'person_box_mode/name_display/date_display/photo_display/show_xref -> module-side configurable person-box renderer',
                'show_person_actions -> module-side chart/actions menu using enabled webtrees chart modules',
                'text/card/border/connector settings -> validated module CSS variables',
                'sex/root card background settings -> validated category-specific card background variables',
                'layout/connectors -> forked webtrees 2.2.6 Hourglass template subset',
            ],
            default => [
                'root_xref -> route xref',
                'ancestor_generations -> route generations',
                'fixed layout -> route style=right',
                'embedded block -> query ajax=1',
            ],
        };
    }

    /**
     * @param array<string,string> $settings
     *
     * @return array{variables:array<string,string>,style_attr:string,wrapper_classes:array<int,string>,custom_styling_active:bool,background_modes:array<string,string>}
     */
    private function configurableStyleConfiguration(array $settings): array
    {
        $variables = [];
        $wrapper_classes = ['ec-hourglass-configurable-scroll'];
        $chart_background_custom = $this->validatedHexColor($settings['chart_background_custom'] ?? '');
        $male_card_background_custom = $this->validatedHexColor($settings['male_card_background_custom'] ?? '');
        $female_card_background_custom = $this->validatedHexColor($settings['female_card_background_custom'] ?? '');
        $unknown_card_background_custom = $this->validatedHexColor($settings['unknown_card_background_custom'] ?? '');
        $root_card_background_custom = $this->validatedHexColor($settings['root_card_background_custom'] ?? '');
        $border_colour_custom = $this->validatedHexColor($settings['border_colour_custom'] ?? '');
        $connector_colour_custom = $this->validatedHexColor($settings['connector_colour_custom'] ?? '');
        $custom_styling_active = false;
        $background_modes = [];

        if ($settings['text_alignment'] !== 'theme_default') {
            $variables['--ec-card-text-align'] = $settings['text_alignment'] === 'left' ? 'left' : 'center';
            $wrapper_classes[] = 'ec-has-text-alignment';
            $custom_styling_active = true;
        }

        if ($settings['card_vertical_alignment'] !== 'theme_default') {
            $variables['--ec-card-content-justify'] = $settings['card_vertical_alignment'] === 'top' ? 'flex-start' : 'center';
            $wrapper_classes[] = 'ec-has-card-vertical-alignment';
            $custom_styling_active = true;
        }

        $variables['--ec-card-min-width'] = match ($settings['card_size']) {
            'compact' => '140px',
            'wide'    => '240px',
            default   => '180px',
        };

        $variables['--ec-card-max-width'] = match ($settings['card_size']) {
            'compact' => '180px',
            'wide'    => '320px',
            default   => '260px',
        };
        $wrapper_classes[] = 'ec-has-card-size';

        if (($settings['chart_background_mode'] ?? self::DEFAULTS['chart_background_mode']) === 'custom' && $chart_background_custom !== '') {
            $variables['--ec-chart-background-custom'] = $chart_background_custom;
            $custom_styling_active = true;
        }

        $font_size = match ($settings['font_size']) {
            'small'  => '0.875rem',
            'normal' => '1rem',
            'large'  => '1.125rem',
            default  => '',
        };

        if ($font_size !== '') {
            $variables['--ec-card-font-size'] = $font_size;
            $wrapper_classes[] = 'ec-has-font-size';
            $custom_styling_active = true;
        }

        $male_background_mode = $settings['male_card_background'];
        $male_background = $this->resolvedCardBackgroundValue($male_background_mode, $male_card_background_custom, 'male');
        $background_modes['male'] = $male_background_mode;

        if ($male_background !== '') {
            $variables['--ec-card-background-male'] = $male_background;
            $wrapper_classes[] = 'ec-has-card-background-male';
            $custom_styling_active = true;
        }

        $female_background_mode = $settings['female_card_background'];
        $female_background = $this->resolvedCardBackgroundValue($female_background_mode, $female_card_background_custom, 'female');
        $background_modes['female'] = $female_background_mode;

        if ($female_background !== '') {
            $variables['--ec-card-background-female'] = $female_background;
            $wrapper_classes[] = 'ec-has-card-background-female';
            $custom_styling_active = true;
        }

        $unknown_background_mode = $settings['unknown_card_background'];
        $unknown_background = $this->resolvedCardBackgroundValue($unknown_background_mode, $unknown_card_background_custom, 'unknown');
        $background_modes['unknown'] = $unknown_background_mode;

        if ($unknown_background !== '') {
            $variables['--ec-card-background-unknown'] = $unknown_background;
            $wrapper_classes[] = 'ec-has-card-background-unknown';
            $custom_styling_active = true;
        }

        $root_background_mode = $settings['root_card_background'];
        $root_background = $this->resolvedCardBackgroundValue($root_background_mode, $root_card_background_custom);
        $background_modes['root'] = $root_background_mode;

        if ($root_background !== '') {
            $variables['--ec-root-background'] = $root_background;
            $wrapper_classes[] = 'ec-has-root-background';
            $custom_styling_active = true;
        }

        $border_colour = match ($settings['border_colour']) {
            'subtle' => 'var(--bs-border-color)',
            'custom' => $border_colour_custom,
            default  => '',
        };

        if ($border_colour !== '') {
            $variables['--ec-card-border-color'] = $border_colour;
            $variables['--ec-root-border-color'] = $border_colour;
            $wrapper_classes[] = 'ec-has-border-colour';
            $wrapper_classes[] = 'ec-has-root-border-colour';
            $custom_styling_active = true;
        }

        $border_width = match ($settings['border_thickness']) {
            'thin'   => '1px',
            'normal' => '2px',
            'thick'  => '3px',
            default  => '',
        };

        if ($border_width !== '') {
            $variables['--ec-card-border-width'] = $border_width;
            $wrapper_classes[] = 'ec-has-border-thickness';
            $custom_styling_active = true;
        }

        $connector_colour = match ($settings['connector_colour']) {
            'subtle' => 'var(--bs-border-color)',
            'custom' => $connector_colour_custom,
            default  => '',
        };

        if ($connector_colour !== '') {
            $variables['--enhanced-charts-line-colour'] = $connector_colour;
            $wrapper_classes[] = 'ec-has-connector-colour';
            $custom_styling_active = true;
        }

        $connector_width = match ($settings['connector_thickness']) {
            'thin'   => '1px',
            'normal' => '2px',
            'thick'  => '3px',
            default  => '',
        };

        if ($connector_width !== '') {
            $variables['--enhanced-charts-line-width'] = $connector_width;
            $wrapper_classes[] = 'ec-has-connector-thickness';
            $custom_styling_active = true;
        }

        $variables['--chart-line'] = 'var(--enhanced-charts-line-width, 2px) solid var(--enhanced-charts-line-colour, var(--bs-border-color))';

        $style_attr = implode(
            ' ',
            array_map(
                static fn (string $name, string $value): string => $name . ':' . $value . ';',
                array_keys($variables),
                $variables
            )
        );

        return [
            'variables'              => $variables,
            'style_attr'             => $style_attr,
            'wrapper_classes'        => array_values(array_unique($wrapper_classes)),
            'custom_styling_active'  => $custom_styling_active,
            'background_modes'       => $background_modes,
        ];
    }

    private function resolvedCardBackgroundValue(string $mode, string $custom_hex, string|null $category = null): string
    {
        return match ($mode) {
            'subtle' => match ($category) {
                'male'    => '#eef6ff',
                'female'  => '#fff0f6',
                'unknown' => '#f3f4f6',
                default   => 'var(--bs-tertiary-bg)',
            },
            'white'  => '#ffffff',
            'custom' => $custom_hex,
            default  => '',
        };
    }

    /**
     * @param array<string,mixed> $chart
     *
     * @return array<int,string>
     */
    private function configurableCardClassNames(array $chart): array
    {
        $classes = [];
        $cards = [];

        if (is_array($chart['root'] ?? null)) {
            $cards[] = $chart['root'];
        }

        foreach ($chart['siblings'] ?? [] as $card) {
            if (is_array($card)) {
                $cards[] = $card;
            }
        }

        foreach ($chart['root_families'] ?? [] as $family) {
            foreach ($family['spouses'] ?? [] as $spouse) {
                if (is_array($spouse)) {
                    $cards[] = $spouse;
                }
            }

            $cards = array_merge($cards, $this->collectConfigurableChildCards($family['children'] ?? []));
        }

        $cards = array_merge($cards, $this->collectConfigurableParentCards($chart['parents'] ?? null));

        foreach ($cards as $card) {
            $classes[] = 'wt-chart-box';
            $classes[] = 'wt-chart-box-' . ($card['sex'] ?? 'u');
            $classes[] = 'ec-configurable-chart-box';
            $classes[] = 'ec-configurable-mode-' . ($card['mode'] ?? 'standard');
            $classes[] = 'ec-card-sex-' . ($card['background_category'] ?? 'unknown');

            if (($card['is_root'] ?? false) === true) {
                $classes[] = 'ec-configurable-root';
            }
        }

        return array_values(array_unique($classes));
    }

    /**
     * @param array<int,array<string,mixed>> $children
     *
     * @return array<int,array<string,mixed>>
     */
    private function collectConfigurableChildCards(array $children): array
    {
        $cards = [];

        foreach ($children as $child) {
            if (is_array($child['person'] ?? null)) {
                $cards[] = $child['person'];
            }

            foreach ($child['spouses'] ?? [] as $spouse) {
                if (is_array($spouse)) {
                    $cards[] = $spouse;
                }
            }

            $cards = array_merge($cards, $this->collectConfigurableChildCards($child['children'] ?? []));
        }

        return $cards;
    }

    /**
     * @param array<string,mixed>|null $parents
     *
     * @return array<int,array<string,mixed>>
     */
    private function collectConfigurableParentCards(array|null $parents): array
    {
        if (!is_array($parents)) {
            return [];
        }

        $cards = [];

        if (is_array($parents['husband'] ?? null)) {
            $cards[] = $parents['husband'];
        }

        if (is_array($parents['wife'] ?? null)) {
            $cards[] = $parents['wife'];
        }

        $cards = array_merge($cards, $this->collectConfigurableParentCards($parents['husband_parents'] ?? null));
        $cards = array_merge($cards, $this->collectConfigurableParentCards($parents['wife_parents'] ?? null));

        return $cards;
    }

    /**
     * @return array<int,string>
     */
    private function configurableConnectorClassNames(): array
    {
        return [
            'wt-chart-horizontal-spacer',
            'wt-chart-horizontal-line',
            'wt-chart-horizontal-first-child',
            'wt-chart-horizontal-middle-child',
            'wt-chart-horizontal-last-child',
            'wt-chart-horizontal-first-parent',
            'wt-chart-horizontal-last-parent',
        ];
    }

    /**
     * @param array<string,mixed> $chart
     *
     * @return array<int,string>
     */
    private function configurableRootCardCategoryClasses(array $chart): array
    {
        if (!is_array($chart['root'] ?? null)) {
            return [];
        }

        $card = $chart['root'];

        return [
            'wt-chart-box',
            'wt-chart-box-' . ($card['sex'] ?? 'u'),
            'ec-configurable-chart-box',
            'ec-configurable-mode-' . ($card['mode'] ?? 'standard'),
            'ec-card-sex-' . ($card['background_category'] ?? 'unknown'),
            'ec-configurable-root',
        ];
    }

    private function validatedHexColor(string $value): string
    {
        return preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value) === 1 ? strtolower($value) : '';
    }

    private function hexColorWithAlpha(string $value, string $alpha): string
    {
        $hex = $this->validatedHexColor($value);

        if ($hex === '') {
            return '';
        }

        if (strlen($hex) === 4) {
            $hex = '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3];
        }

        return $hex . $alpha;
    }

    private function moduleService(): ModuleService
    {
        return Registry::container()->get(ModuleService::class);
    }

    private function renderTemplate(string $template, array $variables = []): string
    {
        extract($variables, EXTR_OVERWRITE);

        ob_start();
        require $this->module_dir . '/resources/views/' . $template . '.phtml';

        return (string) ob_get_clean();
    }
}
