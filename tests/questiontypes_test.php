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
 * PHPUnit questionnaire generator tests
 *
 * @package    mod_questionnaire
 * @copyright  2015 Mike Churchward (mike@churchward.ca)
 * @author     Mike Churchward
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_questionnaire;

use mod_questionnaire\local\question\question;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/questionnaire/classes/local/question/question.php');

/**
 * Unit tests for questionnaire_questiontypes_testcase.
 * @group mod_questionnaire
 */
final class questiontypes_test extends \advanced_testcase {
    /**
     * Create a check boxes test question.
     *
     * @return void
     *
     * @covers \mod_questionnaire\questiontypes_test::create_test_question
     */
    public function test_create_question_checkbox(): void {
        $this->create_test_question_with_choices(
            QUESCHECK,
            '\\mod_questionnaire\\local\\question\\check',
            ['content' => 'Check one']
        );
    }

    /**
     * Create a date test question.
     *
     * @return void
     *
     * @covers \mod_questionnaire\questiontypes_test::create_test_question
     */
    public function test_create_question_date(): void {
        $this->create_test_question(QUESDATE, '\\mod_questionnaire\\local\\question\\date', ['content' => 'Enter a date']);
    }

    /**
     * Create a dropdown box test question.
     *
     * @return void
     *
     * @covers \mod_questionnaire\questiontypes_test::create_test_question
     */
    public function test_create_question_dropdown(): void {
        $this->create_test_question_with_choices(
            QUESDROP,
            '\\mod_questionnaire\\local\\question\\drop',
            ['content' => 'Select one']
        );
    }

    /**
     * Create an essay test question.
     *
     * @return void
     *
     * @covers \mod_questionnaire\questiontypes_test::create_test_question
     */
    public function test_create_question_essay(): void {
        $questiondata = [
            'content' => 'Enter an essay',
            'length' => 0,
            'precise' => 5,
        ];
        $this->create_test_question(QUESESSAY, '\\mod_questionnaire\\local\\question\\essay', $questiondata);
    }

    /**
     * Create a sectiontext test question.
     *
     * @return void
     *
     * @covers \mod_questionnaire\questiontypes_test::create_test_question
     */
    public function test_create_question_sectiontext(): void {
        $this->create_test_question(
            QUESSECTIONTEXT,
            '\\mod_questionnaire\\local\\question\\sectiontext',
            ['name' => null, 'content' => 'This a section label.']
        );
    }

    /**
     * Create a numerical test question.
     *
     * @return void
     *
     * @covers \mod_questionnaire\questiontypes_test::create_test_question
     */
    public function test_create_question_numeric(): void {
        $questiondata = [
            'content' => 'Enter a number',
            'length' => 10,
            'precise' => 0,
        ];
        $this->create_test_question(QUESNUMERIC, '\\mod_questionnaire\\local\\question\\numerical', $questiondata);
    }

    /**
     * Create a radio test question.
     *
     * @return void
     *
     * @covers \mod_questionnaire\questiontypes_test::create_test_question
     */
    public function test_create_question_radiobuttons(): void {
        $this->create_test_question_with_choices(
            QUESRADIO,
            '\\mod_questionnaire\\local\\question\\radio',
            ['content' => 'Choose one']
        );
    }

    /**
     * Create a rate test question.
     *
     * @return void
     *
     * @covers \mod_questionnaire\questiontypes_test::create_test_question
     */
    public function test_create_question_ratescale(): void {
        $this->create_test_question_with_choices(
            QUESRATE,
            '\\mod_questionnaire\\local\\question\\rate',
            ['content' => 'Rate these']
        );
    }

    /**
     * Create a text test question.
     *
     * @return void
     *
     * @covers \mod_questionnaire\questiontypes_test::create_test_question
     */
    public function test_create_question_textbox(): void {
        $questiondata = [
            'content' => 'Enter some text',
            'length' => 20,
            'precise' => 25,
        ];
        $this->create_test_question(QUESTEXT, '\\mod_questionnaire\\local\\question\\text', $questiondata);
    }

    /**
     * Create a slider test question.
     *
     * @return void
     *
     * @covers \mod_questionnaire\questiontypes_test::create_test_question
     */
    public function test_create_question_slider(): void {
        $questiondata = ['content' => 'Enter a number'];
        $this->create_test_question(QUESSLIDER, '\\mod_questionnaire\\local\\question\\slider', $questiondata);
    }

    /**
     * Create a yes/no test question.
     *
     * @return void
     *
     * @covers \mod_questionnaire\questiontypes_test::create_test_question
     */
    public function test_create_question_yesno(): void {
        $this->create_test_question(QUESYESNO, '\\mod_questionnaire\\local\\question\\yesno', ['content' => 'Enter yes or no']);
    }

    /**
     * A required question renders its required marker in the survey display tags by default.
     *
     * @covers \mod_questionnaire\local\question\question::questionstart_survey_display
     */
    public function test_questionstart_survey_display_renders_required_marker(): void {
        $question = $this->create_required_question();

        $pagetags = $question->questionstart_survey_display(1);

        $this->assertStringContainsString(get_string('required', 'questionnaire'), $pagetags->required);
    }

    /**
     * The readonly flag (used by the response-review paths) suppresses the required marker.
     *
     * @covers \mod_questionnaire\local\question\question::questionstart_survey_display
     */
    public function test_questionstart_survey_display_readonly_suppresses_required(): void {
        $question = $this->create_required_question();

        $pagetags = $question->questionstart_survey_display(1, null, null, false, true);

        $this->assertSame('', $pagetags->required);
    }

    /**
     * Choice options rendered by radio and yes/no questions get HTML ids that stay unique across questions
     * and across repeated renders of the same question in one request.
     *
     * @covers \mod_questionnaire\local\question\question::next_choice_id
     * @covers \mod_questionnaire\local\question\radio::question_survey_display
     * @covers \mod_questionnaire\local\question\yesno::question_survey_display
     */
    public function test_choice_ids_are_unique(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire');
        $questionnaire = $generator->create_test_questionnaire(
            $course,
            QUESRADIO,
            ['content' => 'Choose one'],
            [(object) ['content' => 'One', 'value' => 1], (object) ['content' => 'Two', 'value' => 2]]
        );
        $generator->create_question(
            $questionnaire,
            ['surveyid' => $questionnaire->surveyid(), 'name' => 'Q2', 'typeid' => QUESYESNO, 'content' => 'Yes or no?']
        );
        $questionnaire = questionnaire::from_instanceid($questionnaire->id());

        $ids = [];
        foreach ([1, 2] as $render) {
            foreach ($questionnaire->questions() as $question) {
                $tags = $question->question_output(new \stdClass(), false);
                $elements = is_array($tags->qformelement->qelements) ?
                    array_column($tags->qformelement->qelements, 'choice') : $tags->qformelement->qelements->choice;
                foreach ($elements as $element) {
                    $this->assertMatchesRegularExpression('/^auto-rb\d{4,}$/', $element->id);
                    $ids[] = $element->id;
                }
            }
        }

        // Two radio choices + yes + no, rendered twice; any optional "no answer" buttons only add to the count.
        $this->assertGreaterThanOrEqual(8, count($ids));
        $this->assertSame($ids, array_unique($ids));
    }

    /**
     * Build a required yes/no question for the survey-display tests.
     *
     * @return question
     */
    private function create_required_question(): question {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire');
        $questionnaire = $generator->create_test_questionnaire(
            $course,
            QUESYESNO,
            ['content' => 'Yes or no?', 'required' => 'y'],
            []
        );
        $questions = $questionnaire->questions();
        return reset($questions);
    }

    // General tests to call from specific tests above.

    /**
     * Create a test question.
     * @param int $qtype
     * @param question $questionclass
     * @param array $questiondata
     * @param null|array $choicedata
     */
    private function create_test_question($qtype, $questionclass, $questiondata = [], $choicedata = null) {
        global $DB;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire');
        $questionnaire = $generator->create_questionnaire(['course' => $course->id]);

        $questiondata['typeid'] = $qtype;
        $questiondata['surveyid'] = $questionnaire->surveyid();
        $questiondata['name'] = isset($questiondata['name']) ? $questiondata['name'] : 'Q1';
        $questiondata['content'] = isset($questiondata['content']) ? $questiondata['content'] : 'Test content';
        $question = $generator->create_question($questionnaire, $questiondata, $choicedata);
        $this->assertInstanceOf($questionclass, $question);
        $this->assertTrue($question->id() > 0);

        // Question object retrieved from the database should have correct data.
        $this->assertEquals($question->typeid(), $qtype);
        foreach ($questiondata as $property => $value) {
            $this->assertEquals($question->$property(), $value);
        }
        if ($question->has_choices()) {
            $this->assertEquals('array', gettype($question->choices));
            $this->assertEquals(count($choicedata), count($question->choices));
            $choicedatum = reset($choicedata);
            foreach ($question->choices as $cid => $choice) {
                $this->assertTrue($DB->record_exists('questionnaire_quest_choice', ['id' => $cid]));
                $this->assertEquals($choice->content, $choicedatum->content);
                $this->assertEquals($choice->value, $choicedatum->value);
                $choicedatum = next($choicedata);
            }
        }

        // Questionnaire object should now have question record(s).
        $questionnaire = \mod_questionnaire\questionnaire::from_instanceid($questionnaire->id());
        $this->assertTrue($DB->record_exists('questionnaire_question', ['id' => $question->id()]));
        $questions = $questionnaire->questions();
        $this->assertEquals('array', gettype($questions));
        $this->assertTrue(array_key_exists($question->id(), $questions));
        $this->assertEquals(1, count($questions));
        if ($questions[$question->id()]->has_choices()) {
            $this->assertEquals(count($choicedata), count($questions[$question->id()]->choices));
        }
    }

    /**
     * Create a test question with choices.
     * @param int $qtype
     * @param question $questionclass
     * @param array $questiondata
     * @param null|array $choicedata
     */
    private function create_test_question_with_choices($qtype, $questionclass, $questiondata = [], $choicedata = null) {
        if ($choicedata === null) {
            $choicedata = [
                (object) ['content' => 'One', 'value' => 1],
                (object) ['content' => 'Two', 'value' => 2],
                (object) ['content' => 'Three', 'value' => 3],
            ];
        }
        $this->create_test_question($qtype, $questionclass, $questiondata, $choicedata);
    }
}
