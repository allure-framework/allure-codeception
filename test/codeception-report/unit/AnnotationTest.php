<?php

declare(strict_types=1);

namespace Qameta\Allure\Codeception\Test\Report\Unit;

use Codeception\Test\Unit;
use Qameta\Allure\Attribute;

final class AnnotationTest extends Unit
{
    #[Attribute\DisplayName('Test title')]
    public function testTitleAnnotation(): void
    {
    }

    #[Attribute\Description('Test description with `markdown`')]
    public function testDescriptionAnnotation(): void
    {
    }

    #[Attribute\Severity(Attribute\Severity::MINOR)]
    public function testSeverityAnnotation(): void
    {
    }

    #[Attribute\Parameter('foo', 'bar')]
    public function testParameterAnnotation(): void
    {
    }

    #[Attribute\Story('Story 1')]
    #[Attribute\Story('Story 2')]
    public function testStoriesAnnotation(): void
    {
    }

    #[Attribute\Feature('Feature 1')]
    #[Attribute\Feature('Feature 2')]
    public function testFeaturesAnnotation(): void
    {
    }
}
