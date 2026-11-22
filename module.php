<?php

declare(strict_types=1);

require_once __DIR__ . '/src/Renderer/NameText.php';
require_once __DIR__ . '/src/Renderer/PersonBoxFormatter.php';
require_once __DIR__ . '/src/Renderer/PersonActionMenuBuilder.php';
require_once __DIR__ . '/src/Renderer/EnhancedHourglassRenderer.php';
require_once __DIR__ . '/src/Renderer/WebtreesHourglassLayoutRenderer.php';
require_once __DIR__ . '/src/EnhancedChartsModule.php';

return new EnhancedCharts\EnhancedChartsModule(__DIR__);
