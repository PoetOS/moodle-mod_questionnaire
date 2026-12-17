<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Unit tests for the date question.
 *
 * @package    mod_questionnaire
 * @copyright  2026 Mike Churchward (mike.churchward@poetopensource.org)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_questionnaire\local\question;

use mod_questionnaire\local\response\response;

/**
 * Unit tests for mod_questionnaire\local\question\date.
 */
#[\PHPUnit\Framework\Attributes\Group('mod_questionnaire')]
#[\PHPUnit\Framework\Attributes\CoversClass(date::class)]
final class date_test extends \advanced_testcase {
    /**
     * A date that cannot be read is shown in the warning as plain text.
     */
    public function test_wrong_date_is_escaped_in_notification(): void {
        $notifications = $this->notifications_for('<b>tomorrow</b>');

        $this->assertStringContainsString('&lt;b&gt;tomorrow&lt;/b&gt;', $notifications);
        $this->assertStringNotContainsString('<b>', $notifications);
    }

    /**
     * A valid date gives no warning.
     */
    public function test_valid_date_has_no_notification(): void {
        $this->assertSame('', $this->notifications_for('2026-12-17'));
    }

    /**
     * Display a date question with the given answer and return its notifications.
     *
     * @param string $value The answer as entered.
     * @return string All notifications joined; empty if there are none.
     */
    private function notifications_for(string $value): string {
        $this->resetAfterTest();
        $this->setAdminUser();
        $questionnaire = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire')
            ->create_test_questionnaire($this->getDataGenerator()->create_course(), QUESDATE);
        $questions = $questionnaire->questions();
        $question = reset($questions);
        $response = response::response_from_webform((object)['rid' => 0, 'q' . $question->id() => $value], [$question]);
        $question->question_output($response, false, [], '1', $questionnaire);
        return implode('', $question->get_notifications() ?: []);
    }
}
