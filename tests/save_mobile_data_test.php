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
 * Unit tests for questionnaire::save_mobile_data().
 *
 * @package    mod_questionnaire
 * @copyright  2026 Mike Churchward (mike.churchward@poetopensource.org)
 * @author     Mike Churchward
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_questionnaire;

defined('MOODLE_INTERNAL') || die();

global $CFG;

/**
 * Tests for questionnaire::save_mobile_data().
 *
 * @group mod_questionnaire
 * @covers \mod_questionnaire\questionnaire::save_mobile_data
 */
final class save_mobile_data_test extends \advanced_testcase {
    // Helpers.

    /**
     * Create a course, questionnaire instance, and one optional-text question.
     * Returns [$questionnaire, $userid].
     *
     * The pagebreak requires at least two questions before it (position >= 2) so that
     * load_questions() does not treat it as a leading break and skip it. We therefore
     * add Q1 + Q2 on page 1, then a pagebreak, then Q3 on page 2.
     *
     * @param bool $addpagebreak Also add a page break + a third text question (for nav tests).
     * @param bool $required Make the first text question required.
     * @return array [$questionnaire, $userid]
     */
    private function make_fixture(bool $addpagebreak = false, bool $required = false): array {
        $this->resetAfterTest();
        $this->setAdminUser();

        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $qgen = $generator->get_plugin_generator('mod_questionnaire');
        $questionnaire = $qgen->create_questionnaire(['course' => $course->id]);

        $surveyid = $questionnaire->surveyid();
        $qgen->create_question($questionnaire, [
            'surveyid' => $surveyid,
            'name'     => 'Q1',
            'typeid'   => QUESTEXT,
            'content'  => 'Enter some text',
            'required' => $required ? 'y' : 'n',
        ]);

        if ($addpagebreak) {
            // Two questions on page 1 push the pagebreak to position >= 2, which is
            // required for load_questions() to recognise it as a real section break.
            $qgen->create_question($questionnaire, [
                'surveyid' => $surveyid,
                'name'     => 'Q2',
                'typeid'   => QUESTEXT,
                'content'  => 'Enter more text',
                'required' => 'n',
            ]);
            $qgen->create_question($questionnaire, [
                'surveyid' => $surveyid,
                'name'     => 'break1',
                'typeid'   => QUESPAGEBREAK,
                'content'  => '',
            ]);
            $qgen->create_question($questionnaire, [
                'surveyid' => $surveyid,
                'name'     => 'Q3',
                'typeid'   => QUESTEXT,
                'content'  => 'Enter final text',
                'required' => 'n',
            ]);
        }

        $user = $generator->create_user();
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        $generator->enrol_user($user->id, $course->id, $studentrole->id);

        // Reload so questions_by_section is populated.
        $questionnaire = questionnaire::from_instanceid($questionnaire->id());

        return [$questionnaire, $user->id];
    }

    // Tests for action = '' (plain save).

    /**
     * A plain save with no action inserts a response record and returns an empty array.
     *
     * @covers \mod_questionnaire\questionnaire::save_mobile_data
     */
    public function test_plain_save_inserts_response(): void {
        global $DB;
        [$questionnaire, $userid] = $this->make_fixture();

        $result = $questionnaire->save_mobile_data($userid, 1, 0, 0, 0, '', []);

        $this->assertIsArray($result);
        $this->assertArrayNotHasKey('warnings', $result);
        $this->assertTrue(
            $DB->record_exists('questionnaire_response', ['questionnaireid' => $questionnaire->id(), 'userid' => $userid])
        );
    }

    /**
     * When completed=1 (reviewing), a plain save must NOT insert a new response.
     *
     * @covers \mod_questionnaire\questionnaire::save_mobile_data
     */
    public function test_plain_save_skips_insert_when_completed(): void {
        global $DB;
        [$questionnaire, $userid] = $this->make_fixture();

        $result = $questionnaire->save_mobile_data($userid, 1, 1, 0, 0, '', []);

        $this->assertIsArray($result);
        $this->assertArrayNotHasKey('warnings', $result);
        $this->assertFalse(
            $DB->record_exists('questionnaire_response', ['questionnaireid' => $questionnaire->id(), 'userid' => $userid])
        );
    }

    /**
     * A required question with no answer returns warnings and a response object; no DB record is created.
     *
     * @covers \mod_questionnaire\questionnaire::save_mobile_data
     */
    public function test_plain_save_returns_warnings_for_missing_required(): void {
        global $DB;
        [$questionnaire, $userid] = $this->make_fixture(false, true); // Required question.

        $result = $questionnaire->save_mobile_data($userid, 1, 0, 0, 0, '', []);

        $this->assertArrayHasKey('warnings', $result);
        $this->assertNotEmpty($result['warnings']);
        $this->assertArrayHasKey('response', $result);
        $this->assertFalse(
            $DB->record_exists('questionnaire_response', ['questionnaireid' => $questionnaire->id(), 'userid' => $userid])
        );
    }

    // Tests for submit=1.

    /**
     * When submit=1 and there are no warnings, the response is committed (complete='y').
     *
     * @covers \mod_questionnaire\questionnaire::save_mobile_data
     */
    public function test_submit_commits_response(): void {
        global $DB;
        [$questionnaire, $userid] = $this->make_fixture();

        $questionnaire->save_mobile_data($userid, 1, 0, 0, 1, '', []);

        $record = $DB->get_record(
            'questionnaire_response',
            ['questionnaireid' => $questionnaire->id(), 'userid' => $userid],
            'complete',
            MUST_EXIST
        );
        $this->assertEquals('y', $record->complete);
    }

    /**
     * When submit=1 but there are warnings (required question unanswered), the response is NOT committed.
     *
     * @covers \mod_questionnaire\questionnaire::save_mobile_data
     */
    public function test_submit_skipped_when_warnings_present(): void {
        global $DB;
        [$questionnaire, $userid] = $this->make_fixture(false, true); // Required question.

        $questionnaire->save_mobile_data($userid, 1, 0, 0, 1, '', []);

        $this->assertFalse(
            $DB->record_exists('questionnaire_response', ['questionnaireid' => $questionnaire->id(), 'userid' => $userid])
        );
    }

    // Tests for action = 'nextpage'.

    /**
     * nextpage action on a two-page questionnaire returns nextpagenum = 2.
     *
     * @covers \mod_questionnaire\questionnaire::save_mobile_data
     */
    public function test_nextpage_returns_next_section_number(): void {
        [$questionnaire, $userid] = $this->make_fixture(true); // Two-page questionnaire.

        $result = $questionnaire->save_mobile_data($userid, 1, 0, 0, 0, 'nextpage', []);

        $this->assertArrayHasKey('nextpagenum', $result);
        $this->assertEquals(2, $result['nextpagenum']);
    }

    // Tests for action = 'previouspage'.

    /**
     * previouspage action from page 2 returns nextpagenum = 1.
     *
     * @covers \mod_questionnaire\questionnaire::save_mobile_data
     */
    public function test_previouspage_returns_previous_section_number(): void {
        [$questionnaire, $userid] = $this->make_fixture(true); // Two-page questionnaire.

        $result = $questionnaire->save_mobile_data($userid, 2, 0, 0, 0, 'previouspage', []);

        $this->assertArrayHasKey('nextpagenum', $result);
        $this->assertEquals(1, $result['nextpagenum']);
    }

    /**
     * previouspage action from page 1 returns nextpagenum = false (no previous page).
     *
     * @covers \mod_questionnaire\questionnaire::save_mobile_data
     */
    public function test_previouspage_returns_false_on_first_page(): void {
        [$questionnaire, $userid] = $this->make_fixture(true);

        $result = $questionnaire->save_mobile_data($userid, 1, 0, 0, 0, 'previouspage', []);

        $this->assertArrayHasKey('nextpagenum', $result);
        $this->assertFalse($result['nextpagenum']);
    }

    /**
     * Submitting from the last page is refused while a required question on an earlier page is unanswered,
     * even when the client claims the questionnaire is completed. The first incomplete page is returned.
     *
     * @covers \mod_questionnaire\questionnaire::save_mobile_data
     */
    public function test_submit_refused_when_earlier_page_incomplete(): void {
        global $DB;
        [$questionnaire, $userid] = $this->make_fixture(true, true); // Required Q1 on page 1, Q3 on page 2.
        $this->setUser($userid);
        $questions = $questionnaire->questions_by_section_all()[2];
        $q3 = reset($questions);

        $page2 = ['response_' . QUESTEXT . '_' . $q3->id() => 'Hello'];

        // Save page 2 only, then submit with completed=1.
        $questionnaire->save_mobile_data($userid, 2, 0, 0, 0, '', $page2);
        $rid = (int)$DB->get_field(
            'questionnaire_response',
            'id',
            ['questionnaireid' => $questionnaire->id(), 'userid' => $userid]
        );
        $result = $questionnaire->save_mobile_data($userid, 2, 1, $rid, 1, '', []);

        $this->assertNotEmpty($result['warnings']);
        $this->assertSame(1, $result['nextpagenum']);
        $this->assertSame(1, $result['response']->sec);
        $this->assertSame('n', $DB->get_field('questionnaire_response', 'complete', ['id' => $rid]));

        // Submitting page 2 again with completed=0 is refused the same way.
        $result = $questionnaire->save_mobile_data($userid, 2, 0, $rid, 1, '', $page2);
        $this->assertSame(1, $result['nextpagenum']);
        $this->assertSame('n', $DB->get_field('questionnaire_response', 'complete', ['id' => $rid]));
    }

    // Tests for answers saved on a new response.

    /**
     * Answers from a plain save with no response id are stored under the newly created response.
     *
     * @covers \mod_questionnaire\questionnaire::save_mobile_data
     */
    public function test_plain_save_stores_answers_under_new_response(): void {
        global $DB;
        [$questionnaire, $userid] = $this->make_fixture();
        $this->setUser($userid);
        $questions = $questionnaire->questions();
        $q1 = reset($questions);

        $questionnaire->save_mobile_data($userid, 1, 0, 0, 0, '', ['response_' . QUESTEXT . '_' . $q1->id() => 'Hello']);

        $rid = (int)$DB->get_field(
            'questionnaire_response',
            'id',
            ['questionnaireid' => $questionnaire->id(), 'userid' => $userid],
            MUST_EXIST
        );
        $this->assertSame('Hello', $DB->get_field(
            'questionnaire_response_text',
            'response',
            ['responseid' => $rid, 'questionid' => $q1->id()]
        ));
        $this->assertFalse($DB->record_exists('questionnaire_response_text', ['responseid' => 0]));
    }

    /**
     * Answers from a nextpage save with no response id are stored under the newly created response.
     *
     * @covers \mod_questionnaire\questionnaire::save_mobile_data
     */
    public function test_nextpage_stores_answers_under_new_response(): void {
        global $DB;
        [$questionnaire, $userid] = $this->make_fixture(true);
        $this->setUser($userid);
        $questions = $questionnaire->questions_by_section_all()[1];
        $q1 = reset($questions);

        $questionnaire->save_mobile_data($userid, 1, 0, 0, 0, 'nextpage', ['response_' . QUESTEXT . '_' . $q1->id() => 'Hello']);

        $rid = (int)$DB->get_field(
            'questionnaire_response',
            'id',
            ['questionnaireid' => $questionnaire->id(), 'userid' => $userid],
            MUST_EXIST
        );
        $this->assertSame('Hello', $DB->get_field(
            'questionnaire_response_text',
            'response',
            ['responseid' => $rid, 'questionid' => $q1->id()]
        ));
        $this->assertFalse($DB->record_exists('questionnaire_response_text', ['responseid' => 0]));
    }

    /**
     * Saving a page again replaces its answers instead of adding a second set.
     *
     * @covers \mod_questionnaire\questionnaire::save_mobile_data
     */
    public function test_plain_save_replaces_page_answers(): void {
        global $DB;
        [$questionnaire, $userid] = $this->make_fixture();
        $this->setUser($userid);
        $questions = $questionnaire->questions();
        $q1 = reset($questions);

        $questionnaire->save_mobile_data($userid, 1, 0, 0, 0, '', ['response_' . QUESTEXT . '_' . $q1->id() => 'First']);
        $rid = (int)$DB->get_field(
            'questionnaire_response',
            'id',
            ['questionnaireid' => $questionnaire->id(), 'userid' => $userid],
            MUST_EXIST
        );
        $questionnaire->save_mobile_data($userid, 1, 0, $rid, 0, '', ['response_' . QUESTEXT . '_' . $q1->id() => 'Second']);

        $answers = $DB->get_records('questionnaire_response_text', ['responseid' => $rid, 'questionid' => $q1->id()]);
        $this->assertCount(1, $answers);
        $this->assertSame('Second', reset($answers)->response);
    }

    // Tests for saves without a response id.

    /**
     * Saves with no response id carry on from the user's response in progress instead of starting another one.
     *
     * @covers \mod_questionnaire\questionnaire::save_mobile_data
     */
    public function test_save_without_response_id_continues_saved_response(): void {
        global $DB;
        [$questionnaire, $userid] = $this->make_fixture(true);
        $this->setUser($userid);
        $questions = $questionnaire->questions_by_section_all()[1];
        $q1 = reset($questions);

        $questionnaire->save_mobile_data($userid, 1, 0, 0, 0, 'nextpage', ['response_' . QUESTEXT . '_' . $q1->id() => 'First']);
        $questionnaire->save_mobile_data($userid, 1, 0, 0, 0, 'nextpage', ['response_' . QUESTEXT . '_' . $q1->id() => 'Second']);
        $questionnaire->save_mobile_data($userid, 1, 0, 0, 0, '', ['response_' . QUESTEXT . '_' . $q1->id() => 'Third']);

        $responses = $DB->get_records('questionnaire_response', ['questionnaireid' => $questionnaire->id(), 'userid' => $userid]);
        $this->assertCount(1, $responses);
        $this->assertSame('Third', $DB->get_field(
            'questionnaire_response_text',
            'response',
            ['responseid' => reset($responses)->id, 'questionid' => $q1->id()]
        ));
    }

    /**
     * A save for a page that does not exist is refused, and no response is created.
     *
     * @covers \mod_questionnaire\questionnaire::save_mobile_data
     */
    public function test_save_refuses_unknown_section(): void {
        global $DB;
        [$questionnaire, $userid] = $this->make_fixture(true);
        $this->setUser($userid);

        foreach ([3, -1] as $sec) {
            try {
                $questionnaire->save_mobile_data($userid, $sec, 0, 0, 0, 'nextpage', []);
                $this->fail('A save for page ' . $sec . ' should be refused.');
            } catch (\invalid_parameter_exception $e) {
                $this->assertFalse(
                    $DB->record_exists('questionnaire_response', ['questionnaireid' => $questionnaire->id(), 'userid' => $userid])
                );
            }
        }
    }
}
