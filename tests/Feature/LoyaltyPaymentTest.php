<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Payment method number 5 can be any business's Cash. Only gk_loyalty_payment_id() may say that it takes loyalty points. */
class LoyaltyPaymentTest extends TestCase
{
    public function test_no_page_takes_number_5_for_loyalty_points(): void
    {
        $found = [];
        foreach (['controllers', 'helpers', 'models', 'views'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path("legacy/application/$dir"), \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                foreach (file($file->getPathname()) as $n => $line) {
                    if (preg_match('/(payment_id\b[\'"]?\s*(==|!=|=|,)|\$(value|payment)->id\s*(==|!=))\s*[\'"]?5\b/', $line)) {
                        $found[] = $file->getFilename().':'.($n + 1);
                    }
                }
            }
        }
        $this->assertSame([], $found);

        $till = file_get_contents(base_path('legacy/frequent_changing/js/pos_script_v7.3.js'));
        $this->assertDoesNotMatchRegularExpression('/payment_id\s*={2,3}\s*5\b|\bid\s*={3}\s*5\b|Number\(id\)\s*!=\s*5\b/', $till);
        $this->assertStringContainsString('id="loyalty_payment_id"', file_get_contents(base_path('legacy/application/views/sale/POS/hidden_input_html.php')));
    }
}
