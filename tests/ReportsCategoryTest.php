<?php

/**
 * @file plugins/generic/ojsbrSubmissionQueueReport/tests/ReportsCategoryTest.php
 *
 * Copyright (c) 2026 OJSBR (https://ojsbr.com)
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class ReportsCategoryTest
 *
 * @brief The link in Statistics > Reports. The plugin grid loads the same category in a
 *        component request, and its router has no getRequestedPage().
 */

namespace APP\plugins\generic\ojsbrSubmissionQueueReport\tests;

use APP\core\Application;
use APP\core\PageRouter;
use APP\plugins\generic\ojsbrSubmissionQueueReport\OjsbrSubmissionQueueReportPlugin;
use PKP\core\PKPComponentRouter;
use PKP\core\PKPRequest;
use PKP\core\PKPRouter;
use PKP\tests\PKPTestCase;

class ReportsCategoryTest extends PKPTestCase
{
    /** @return string[] names of the plugins the hook leaves in the category */
    protected function pluginsWith(PKPRouter $router): array
    {
        $request = Application::get()->getRequest();
        $before = $request->getRouter();
        $request->setRouter($router);
        try {
            $plugins = [];
            (new OjsbrSubmissionQueueReportPlugin())->callbackReportsLoaded('PluginRegistry::categoryLoaded::reports', [&$plugins]);
            return array_keys($plugins);
        } finally {
            if ($before) {
                $request->setRouter($before);
            }
        }
    }

    protected function pageRouter(string $page): PageRouter
    {
        return new class ($page) extends PageRouter {
            public function __construct(protected string $page)
            {
            }

            public function getRequestedPage(PKPRequest $request): string
            {
                return $this->page;
            }
        };
    }

    public function testThePluginGridDoesNotFail(): void
    {
        $this->assertSame([], $this->pluginsWith(new PKPComponentRouter()));
    }

    public function testTheReportIsListedOnlyInStatistics(): void
    {
        $this->assertSame(['OjsbrSubmissionQueueReportLink'], $this->pluginsWith($this->pageRouter('stats')));
        $this->assertSame([], $this->pluginsWith($this->pageRouter('management')));
    }
}
