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
 * Unit tests for question::form_update.
 *
 * @package    mod_questionnaire
 * @copyright  2026 Mike Churchward (mike.churchward@poetopensource.org)
 * @author     Mike Churchward
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_questionnaire\local\question;

/**
 * Unit tests for mod_questionnaire\local\question\question.
 */
#[\PHPUnit\Framework\Attributes\Group('mod_questionnaire')]
#[\PHPUnit\Framework\Attributes\CoversMethod(question::class, 'form_update')]
#[\PHPUnit\Framework\Attributes\CoversMethod(question::class, 'duplicate')]
final class question_test extends \advanced_testcase {
    /**
     * A new question and its dependencies go into the questionnaire's own survey, whatever survey id was posted.
     */
    public function test_form_update_ignores_posted_survey_id(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire');
        $courses = [$this->getDataGenerator()->create_course(), $this->getDataGenerator()->create_course()];
        $mine = $generator->create_test_questionnaire($courses[0], QUESTEXT, ['content' => 'Mine']);
        $other = $generator->create_test_questionnaire($courses[1], QUESTEXT, ['content' => 'Other']);
        $existingqid = (int)array_key_first($mine->questions());

        [$question] = $mine->survey()->prep_question_for_form(0, QUESTEXT);
        $question->form_update((object)[
            'qid' => 0,
            'sid' => $other->surveyid(),
            'typeid' => QUESTEXT,
            'name' => 'Planted',
            'length' => 20,
            'precise' => 25,
            'required' => 'n',
            'content' => ['text' => '<p>Planted</p>', 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()],
            'dependquestions_and' => [$existingqid . ',0'],
            'dependlogic_and' => [1],
        ], $mine);

        $record = $DB->get_record('questionnaire_question', ['name' => 'Planted'], '*', MUST_EXIST);
        $this->assertEquals($mine->surveyid(), $record->surveyid);
        $dependency = $DB->get_record('questionnaire_dependency', ['questionid' => $record->id], '*', MUST_EXIST);
        $this->assertEquals($mine->surveyid(), $dependency->surveyid);
        $this->assertFalse($DB->record_exists('questionnaire_question', ['surveyid' => $other->surveyid(), 'name' => 'Planted']));
    }

    /**
     * Saving the question form records whether its author is trusted.
     *
     * @covers \mod_questionnaire\local\question\question::content_trust
     */
    public function test_form_update_records_content_trust(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $questionnaire = $this->create_questionnaire();

        $this->assertSame(0, $this->save_question($questionnaire, 'Untrusted', '<p>Pick</p>')->content_trust());

        set_config('enabletrusttext', 1);
        $this->assertSame(1, $this->save_question($questionnaire, 'Trusted', '<p>Pick</p>')->content_trust());
    }

    /**
     * With trusted content off, the author's markup is kept when the question is saved, edited again and shown.
     *
     * @covers \mod_questionnaire\local\question\question::format_content
     * @covers \mod_questionnaire\local\survey\survey::prep_question_for_form
     */
    public function test_author_markup_kept_for_editing_and_display(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $questionnaire = $this->create_questionnaire();
        $html = '<details><summary>More</summary><p>Detail</p></details><iframe src="https://example.com/embed"></iframe>';
        $question = $this->save_question($questionnaire, 'Rich', $html);

        $this->assertSame(0, $question->content_trust());
        $this->assertSame($html, $question->content());

        $questionnaire = \mod_questionnaire\questionnaire::from_instanceid($questionnaire->id());
        [, $editorcontent] = $questionnaire->survey()->prep_question_for_form($question->id(), QUESTEXT);
        $this->assertSame($html, $editorcontent['text']);

        $shown = $question->format_content($question->content(), ['para' => false]);
        $this->assertStringContainsString('<details><summary>More</summary>', $shown);
        $this->assertStringContainsString('<iframe src="https://example.com/embed"></iframe>', $shown);
    }

    /**
     * Create a questionnaire with one text question.
     *
     * @return \mod_questionnaire\questionnaire
     */
    private function create_questionnaire(): \mod_questionnaire\questionnaire {
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire');
        return $generator->create_test_questionnaire($this->getDataGenerator()->create_course());
    }

    /**
     * Save a new text question through the question form and load it back.
     *
     * @param \mod_questionnaire\questionnaire $questionnaire
     * @param string $name
     * @param string $text
     * @return question
     */
    private function save_question(\mod_questionnaire\questionnaire $questionnaire, string $name, string $text): question {
        global $DB;
        [$question] = $questionnaire->survey()->prep_question_for_form(0, QUESTEXT);
        $question->form_update((object)[
            'qid' => 0, 'typeid' => QUESTEXT, 'name' => $name, 'length' => 20, 'precise' => 25, 'required' => 'n',
            'content' => ['text' => $text, 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()],
        ], $questionnaire);
        $id = $DB->get_field('questionnaire_question', 'id', ['name' => $name], MUST_EXIST);
        return question::question_builder(QUESTEXT, (int)$id);
    }

    /**
     * Duplicating a question copies its fields and choices into another survey, leaving the original as it was.
     */
    public function test_duplicate(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire');
        $course = $this->getDataGenerator()->create_course();
        $questionnaire = $generator->create_questionnaire(['course' => $course->id]);
        $target = $generator->create_questionnaire(['course' => $course->id]);
        $original = $generator->create_question($questionnaire, [
            'surveyid' => $questionnaire->surveyid(), 'typeid' => QUESRADIO, 'name' => 'Q1', 'content' => 'Pick one',
            'required' => 'y', 'length' => 1, 'precise' => 0, 'contenttrust' => 1,
        ], ['One', 'Two', 'Three']);
        $original = question::question_builder(QUESRADIO, $original->id());

        $copy = $original->duplicate($target->surveyid(), 4);

        $this->assertInstanceOf(radio::class, $copy);
        $this->assertNotEquals($original->id(), $copy->id());
        $fields = ['typeid', 'name', 'content', 'contenttrust', 'required', 'length', 'precise', 'deleted', 'extradata'];
        $row = fn(int $id) => array_intersect_key(
            (array)$DB->get_record('questionnaire_question', ['id' => $id]),
            array_flip(array_merge($fields, ['surveyid', 'position']))
        );
        $this->assertEquals(
            ['surveyid' => $target->surveyid(), 'position' => 4] + array_intersect_key($row($original->id()), array_flip($fields)),
            $row($copy->id())
        );

        $choices = fn(int $questionid) => array_values($DB->get_records_menu(
            'questionnaire_quest_choice',
            ['questionid' => $questionid],
            'id',
            'id, content'
        ));
        $this->assertEquals(['One', 'Two', 'Three'], $choices($copy->id()));
        $this->assertEquals(['One', 'Two', 'Three'], array_values(array_column($copy->choices, 'content')));
        $this->assertEquals(['One', 'Two', 'Three'], $choices($original->id()));
        $this->assertEquals(1, $DB->count_records('questionnaire_question', ['surveyid' => $questionnaire->surveyid()]));
    }
}
