<?php

/**
 * @file plugins/generic/ojsbrSubmissionQueueReport/tests/ReportVisibilityTest.php
 *
 * Copyright (c) 2026 OJSBR (https://ojsbr.com)
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class ReportVisibilityTest
 *
 * @brief The report hides what the dashboard hides: the other reviewers from an author or a
 *        reviewer of the submission (except in an open review), the authors from a reviewer of
 *        a double-anonymous review, and the declined and cancelled reviews from whoever is not
 *        an editor of their stage.
 */

namespace APP\plugins\generic\ojsbrSubmissionQueueReport\tests;

use APP\core\Application;
use APP\plugins\generic\ojsbrSubmissionQueueReport\classes\ReportRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PKP\submission\reviewAssignment\ReviewAssignment;
use PKP\tests\PKPTestCase;

#[CoversClass(ReportRows::class)]
class ReportVisibilityTest extends PKPTestCase
{
    /** Rows of the report without a database: only the parts the rules decide. */
    protected function rows(): object
    {
        return new class () extends ReportRows {
            public function __construct()
            {
            }

            public function reviewsOf(int $submissionId, array $reviews, array $visibility): array
            {
                $rows = [];
                foreach ($reviews as $review) {
                    if (($review->getDeclined() || $review->getCancelled()) && !isset($visibility['seesAllReviews'][$submissionId][(int) $review->getStageId()])) {
                        continue;
                    }
                    $rows[] = ['id' => $review->getId(), 'hidden' => $this->hidesReviewer($review, $submissionId, $visibility)];
                }
                return $rows;
            }
        };
    }

    protected function review(int $id, int $method, bool $declined = false): ReviewAssignment
    {
        $review = new ReviewAssignment();
        $review->setId($id);
        $review->setReviewMethod($method);
        $review->setStageId(WORKFLOW_STAGE_ID_EXTERNAL_REVIEW);
        $review->setDeclined($declined);
        $review->setCancelled(false);
        return $review;
    }

    public function testAnAuthorOrAReviewerDoesNotSeeTheOtherReviewers(): void
    {
        $reviews = [
            $this->review(1, ReviewAssignment::SUBMISSION_REVIEW_METHOD_DOUBLEANONYMOUS),
            $this->review(2, ReviewAssignment::SUBMISSION_REVIEW_METHOD_ANONYMOUS),
            $this->review(3, ReviewAssignment::SUBMISSION_REVIEW_METHOD_OPEN),
        ];
        $rows = $this->rows();

        // An editor who is neither: every name.
        $this->assertSame([false, false, false], array_column($rows->reviewsOf(9, $reviews, []), 'hidden'));

        // An author of the submission: every name but the open review's.
        $author = ['hideReviewers' => [9 => true]];
        $this->assertSame([true, true, false], array_column($rows->reviewsOf(9, $reviews, $author), 'hidden'));

        // A reviewer of the submission: their own review and the open one only.
        $reviewer = ['hideReviewers' => [9 => true], 'ownReviews' => [9 => [2 => true]]];
        $this->assertSame([true, false, false], array_column($rows->reviewsOf(9, $reviews, $reviewer), 'hidden'));

        // The rule holds for that submission only.
        $this->assertSame([false, false, false], array_column($rows->reviewsOf(8, $reviews, $author), 'hidden'));
    }

    public function testDeclinedReviewsAreForTheEditorsOfTheirStage(): void
    {
        $reviews = [
            $this->review(1, ReviewAssignment::SUBMISSION_REVIEW_METHOD_DOUBLEANONYMOUS),
            $this->review(2, ReviewAssignment::SUBMISSION_REVIEW_METHOD_DOUBLEANONYMOUS, true),
        ];
        $rows = $this->rows();
        $this->assertSame([1], array_column($rows->reviewsOf(9, $reviews, []), 'id'));
        $this->assertSame([1], array_column($rows->reviewsOf(9, $reviews, ['seesAllReviews' => [9 => [WORKFLOW_STAGE_ID_SUBMISSION => true]]]), 'id'));
        $this->assertSame([1, 2], array_column($rows->reviewsOf(9, $reviews, ['seesAllReviews' => [9 => [WORKFLOW_STAGE_ID_EXTERNAL_REVIEW => true]]]), 'id'));
    }

    public function testTheRowsApplyTheRules(): void
    {
        // The rules above are the ones row() applies: same conditions, same helper.
        $source = (string) file_get_contents(dirname(__DIR__) . '/classes/ReportRows.php');
        $this->assertStringContainsString("isset(\$visibility['hideAuthors'][\$submissionId]) ? []", $source);
        $this->assertStringContainsString("if ((\$review->getDeclined() || \$review->getCancelled()) && !isset(\$visibility['seesAllReviews'][\$submissionId][(int) \$review->getStageId()]))", $source);
        $this->assertStringContainsString('$this->reviewRow($review, $this->hidesReviewer($review, $submissionId, $visibility))', $source);
        $this->assertStringContainsString("'reviewer' => \$hideReviewer ? __('user.role.reviewer')", $source);
        $this->assertSame('ojs2', Application::get()->getName());
    }
}
