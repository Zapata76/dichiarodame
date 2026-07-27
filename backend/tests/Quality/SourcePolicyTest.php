<?php

declare(strict_types=1);

/**
 * Purpose: Exercises positive and negative sentinels for repository source policies.
 * Boundaries:
 * - Sentinels are fictional strings and never copied from user or broker data.
 */

namespace DichiaroDaMe\Tests\Quality;

use DichiaroDaMe\Quality\SourcePolicy;
use PHPUnit\Framework\TestCase;

final class SourcePolicyTest extends TestCase
{
    public function testFileLimitProvidesStrictControllerAndTestCaps(): void
    {
        self::assertSame(180, SourcePolicy::hardFileLimit('backend/src/ExampleController.php'));
        self::assertSame(500, SourcePolicy::hardFileLimit('backend/tests/ExampleTest.php'));
    }

    public function testPurposeHeaderRequiresPurposeAndPhpStrictTypes(): void
    {
        $valid = "<?php\ndeclare(strict_types=1);\n/** Purpose: synthetic. */";
        self::assertTrue(SourcePolicy::hasPurposeHeader($valid, 'php'));
        self::assertFalse(SourcePolicy::hasPurposeHeader('<?php echo 1;', 'php'));
    }

    public function testPiiSentinelFindsEmailAndIgnoresNormalTechnicalText(): void
    {
        $sentinel = 'tester' . '@' . 'example' . '.invalid';
        self::assertContains('email address', SourcePolicy::piiKinds($sentinel));
        self::assertSame([], SourcePolicy::piiKinds('synthetic fixture without identifiers'));
    }

    public function testForbiddenPatternSentinelHasPositiveAndNegativeCases(): void
    {
        $patterns = ['service worker' => '/serviceWorker\.register/'];
        self::assertSame(
            ['service worker'],
            SourcePolicy::matchingPatterns('serviceWorker.register("/sw.js")', $patterns)
        );
        self::assertSame([], SourcePolicy::matchingPatterns('bootstrapApplication(App)', $patterns));
    }

    public function testFunctionLengthReturnsNamedFunctionSize(): void
    {
        $source = "<?php\nfunction small(): void\n{\n    return;\n}\n";
        $functions = SourcePolicy::phpFunctionLengths($source);
        self::assertSame('small', $functions[0]['name']);
        self::assertGreaterThanOrEqual(3, $functions[0]['lines']);
    }
}
