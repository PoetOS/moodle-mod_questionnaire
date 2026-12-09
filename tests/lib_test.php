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
use mod_questionnaire\local\survey\survey;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/questionnaire/lib.php');
require_once($CFG->dirroot . '/mod/questionnaire/classes/local/question/question.php');

/**
 * Unit tests for questionnaire_lib_testcase.
 * @group mod_questionnaire
 */
final class lib_test extends \advanced_testcase {
    /**
     * Test for questionnaire_supports.
     *
     * @return void
     *
     * @covers \questionnaire_supports
     */
    public function test_questionnaire_supports(): void {
        $this->assertTrue(questionnaire_supports(FEATURE_BACKUP_MOODLE2));
        $this->assertFalse(questionnaire_supports(FEATURE_COMPLETION_TRACKS_VIEWS));
        $this->assertTrue(questionnaire_supports(FEATURE_COMPLETION_HAS_RULES));
        $this->assertFalse(questionnaire_supports(FEATURE_GRADE_HAS_GRADE));
        $this->assertFalse(questionnaire_supports(FEATURE_GRADE_OUTCOMES));
        $this->assertTrue(questionnaire_supports(FEATURE_GROUPINGS));
        $this->assertTrue(questionnaire_supports(FEATURE_GROUPS));
        $this->assertTrue(questionnaire_supports(FEATURE_MOD_INTRO));
        $this->assertTrue(questionnaire_supports(FEATURE_SHOW_DESCRIPTION));
        $this->assertNull(questionnaire_supports('unknown option'));
    }

    /**
     * Test for questionnaire_get_extra_capabilities.
     *
     * @return void
     *
     * @covers \questionnaire_get_extra_capabilities
     */
    public function test_questionnaire_get_extra_capabilities(): void {
        $caps = questionnaire_get_extra_capabilities();
        $this->assertIsArray($caps);
        $this->assertEquals(1, count($caps));
        $this->assertEquals('moodle/site:accessallgroups', reset($caps));
    }

    /**
     * Test for questionnaire_add_instance.
     *
     * @return void
     * @throws moodle_exception
     *
     * @covers \questionnaire_add_instance
     */
    public function test_add_instance(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();

        // Create test data as a record.
        $questdata = new \stdClass();
        $questdata->course = $course->id;
        $questdata->coursemodule = '';
        $questdata->name = 'Test questionnaire';
        $questdata->intro = 'Intro to test questionnaire.';
        $questdata->introformat = FORMAT_HTML;
        $questdata->qtype = 1;
        $questdata->respondenttype = 'anonymous';
        $questdata->respeligible = 'none';
        $questdata->respview = 2;
        $questdata->opendate = 99;
        $questdata->closedate = 50;
        $questdata->resume = 1;
        $questdata->navigate = 1;
        $questdata->grade = 100;
        $questdata->timemodified = 3;
        $questdata->completionsubmit = 1;
        $questdata->autonum = 1;
        $questdata->create = 'new-0';

        // Call add_instance with the data.
        $this->assertTrue(questionnaire_add_instance($questdata) > 0);
    }

    /**
     * Test for questionnaire_update_instance().
     *
     * @return void
     * @throws dml_exception
     *
     * @covers \questionnaire_update_instance
     */
    public function test_update_instance(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        /** @var mod_questionnaire_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire');
        /** @var questionnaire $questionnaire */
        $questionnaire = $generator->create_questionnaire(['course' => $course->id]);

        $qid = $questionnaire->id();
        $this->assertTrue($qid > 0);

        // Change all the default values.
        // Note, we need to get the actual db row to do an update to it.
        $qrow = $DB->get_record('questionnaire', ['id' => $qid]);
        $qrow->qtype = 1;
        $qrow->respondenttype = 'anonymous';
        $qrow->respeligible = 'none';
        $qrow->respview = 2;
        $qrow->opendate = 99;
        $qrow->closedate = 50;
        $qrow->resume = 1;
        $qrow->navigate = 1;
        $qrow->grade = 100;
        $qrow->completionsubmit = 1;
        $qrow->autonum = 1;
        $qrow->coursemodule = $questionnaire->coursemodule()->id;

        // Moodle update form passes "instance" instead of "id" to [mod]_update_instance.
        $qrow->instance = $qid;
        // Grade function needs the "cm" "idnumber" field.
        $qrow->cmidnumber = '';

        $this->assertTrue(questionnaire_update_instance($qrow));

        $questrecord = $DB->get_record('questionnaire', ['id' => $qid]);
        $this->assertNotEmpty($questrecord);
        $this->assertEquals($qrow->qtype, $questrecord->qtype);
        $this->assertEquals($qrow->respondenttype, $questrecord->respondenttype);
        $this->assertEquals($qrow->respeligible, $questrecord->respeligible);
        $this->assertEquals($qrow->respview, $questrecord->respview);
        $this->assertEquals($qrow->opendate, $questrecord->opendate);
        $this->assertEquals($qrow->closedate, $questrecord->closedate);
        $this->assertEquals($qrow->resume, $questrecord->resume);
        $this->assertEquals($qrow->navigate, $questrecord->navigate);
        $this->assertEquals($qrow->grade, $questrecord->grade);
        $this->assertEquals($qrow->sid, $questrecord->sid);
        $this->assertEquals($qrow->completionsubmit, $questrecord->completionsubmit);
        $this->assertEquals($qrow->autonum, $questrecord->autonum);
    }

    /**
     * Test for questionnaire_delete_instance().
     *
     * Need to verify that delete_instance deletes all data associated with a questionnaire.
     *
     * @return void
     * @throws dml_exception
     *
     * @covers \questionnaire_delete_instance
     */
    public function test_delete_instance(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        // Set up a new questionnaire.
        $questiondata = [];
        $questiondata['content'] = 'Enter yes or no';
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire');
        $questionnaire = $generator->create_test_questionnaire($course, QUESYESNO, $questiondata);

        $questions = $questionnaire->questions();
        $question = reset($questions);

        // Add a response for the question.
        $response = $generator->create_question_response($questionnaire, $question, 'y');

        // Get records for database deletion confirmation.
        $survey = $DB->get_record('questionnaire_survey', ['id' => $questionnaire->surveyid()]);

        // Now delete it all.
        $this->assertTrue(questionnaire_delete_instance($questionnaire->id()));
        $this->assertEmpty($DB->get_record('questionnaire', ['id' => $questionnaire->id()]));
        $this->assertEmpty($DB->get_record('questionnaire_survey', ['id' => $questionnaire->surveyid()]));
        $this->assertEmpty($DB->get_records('questionnaire_question', ['surveyid' => $survey->id]));
        $this->assertEmpty($DB->get_records('questionnaire_response', ['questionnaireid' => $questionnaire->id()]));
        $this->assertEmpty($DB->get_records('questionnaire_response_bool', ['responseid' => $response->id]));
        $this->assertEmpty($DB->get_records('event', ["modulename" => 'questionnaire', "instance" => $questionnaire->id()]));
    }

    /**
     * Test for questionnaire_user_outline().
     *
     * @return void
     * @throws coding_exception
     *
     * @covers \questionnaire_user_outline
     */
    public function test_questionnaire_user_outline(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire');
        $questiondata = [];
        $questiondata['content'] = 'Enter yes or no';
        $questionnaire = $generator->create_test_questionnaire($course, QUESYESNO, $questiondata);

        // Test for correct "no response" values.
        $outline = questionnaire_user_outline($course, $user, null, $questionnaire);
        $this->assertEquals(get_string("noresponses", "questionnaire"), $outline->info);

        // Test for a user with one response.
        $questions = $questionnaire->questions();
        $generator->create_question_response($questionnaire, reset($questions), 'y', $user->id);
        $outline = questionnaire_user_outline($course, $user, null, $questionnaire);
        $this->assertEquals('1 ' . get_string("response", "questionnaire"), $outline->info);
    }

    /**
     * Test for questionnaire_user_complete().
     *
     * @return void
     * @throws coding_exception
     *
     * @covers \questionnaire_user_complete
     */
    public function test_questionnaire_user_complete(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire');
        $questionnaire = $generator->create_test_questionnaire($course, QUESYESNO);

        $this->assertTrue(questionnaire_user_complete($course, $user, null, $questionnaire));
        $this->expectOutputString(get_string('noresponses', 'questionnaire'));
    }

    /**
     * Test for questionnaire_print_recent_activity().
     *
     * @return void
     *
     * @covers \questionnaire_print_recent_activity
     */
    public function test_questionnaire_print_recent_activity(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertFalse(questionnaire_print_recent_activity(null, null, null));
    }

    /**
     * Test for questionnaire_grades().
     *
     * @return void
     *
     * @covers \questionnaire_grades
     */
    public function test_questionnaire_grades(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertNull(questionnaire_grades(null));
    }

    /**
     * Test for questionnaire_get_user_grades().
     *
     * @return void
     *
     * @covers \questionnaire_get_user_grades
     */
    public function test_questionnaire_get_user_grades(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire');
        $questionnaire = $generator->create_test_questionnaire($course);

        // Test for an array when user specified.
        $grades = questionnaire_get_user_grades($questionnaire, $user->id);
        $this->assertIsArray($grades);

        // Test for an array when no user specified.
        $grades = questionnaire_get_user_grades($questionnaire);
        $this->assertIsArray($grades);
    }

    /**
     * Test for questionnaire_update_grades().
     *
     * @return void
     *
     * @covers \questionnaire_update_grades
     */
    public function test_questionnaire_update_grades(): void {
        // Don't know how to test this yet! It doesn't return anything.
        $this->assertNull(questionnaire_update_grades());
    }

    /**
     * Test for questionnaire_grade_item_update().
     *
     * @return void
     *
     * @covers \questionnaire_grade_item_update
     */
    public function test_questionnaire_grade_item_update(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire');
        $questionnaire = $generator->create_test_questionnaire($course);
        $questionnaire->cmidnumber = $questionnaire->coursemodule()->idnumber;
        $questionnaire->courseid = $questionnaire->course()->id;
        $this->assertEquals(GRADE_UPDATE_OK, questionnaire_grade_item_update($questionnaire));
    }

    /**
     * Test for questionnaire_restore_deleted_question().
     *
     * @return void
     *
     * @covers \mod_questionnaire\questionnaire::restore_deleted_question
     */
    public function test_questionnaire_restore_deleted_question(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire');
        $questionnaire = $generator->create_test_questionnaire($course);
        $sid = $questionnaire->surveyid();

        // Add three questions.
        $q1 = $DB->insert_record('questionnaire_question', [
            'surveyid' => $sid, 'typeid' => 1, 'position' => 1, 'deleted' => null, 'content' => 'Q1']);
        $q2 = $DB->insert_record('questionnaire_question', [
            'surveyid' => $sid, 'typeid' => 1, 'position' => 2, 'deleted' => null, 'content' => 'Q2']);
        $q3 = $DB->insert_record('questionnaire_question', [
            'surveyid' => $sid, 'typeid' => 1, 'position' => 3, 'deleted' => null, 'content' => 'Q3']);

        // Delete Q2 and Q3.
        $DB->set_field('questionnaire_question', 'deleted', 1234567890, ['id' => $q2]);
        $DB->set_field('questionnaire_question', 'deleted', 1234567891, ['id' => $q3]);

        // Restore Q2.
        survey::restore_deleted_question($q2, $sid);
        $restoredq2 = $DB->get_record('questionnaire_question', ['id' => $q2]);
        $this->assertNull($restoredq2->deleted);
        $this->assertEquals(2, $restoredq2->position); // Should be after Q1.

        // Restore Q3.
        survey::restore_deleted_question($q3, $sid);
        $restoredq3 = $DB->get_record('questionnaire_question', ['id' => $q3]);
        $this->assertNull($restoredq3->deleted);
        $this->assertEquals(3, $restoredq3->position); // Should be after Q2.

        // Check for no duplicate positions.
        $positions = $DB->get_fieldset_select('questionnaire_question', 'position', 'surveyid = ?', [$sid]);
        $this->assertCount(count(array_unique($positions)), $positions);
    }

    /**
     * Every capability gives its default roles under 'archetypes'; the 'legacy' key is a Moodle 1.9 fallback.
     *
     * @coversNothing
     */
    public function test_capability_definitions_use_archetypes(): void {
        global $CFG;
        $capabilities = [];
        include($CFG->dirroot . '/mod/questionnaire/db/access.php');
        $this->assertNotEmpty($capabilities);
        foreach ($capabilities as $name => $definition) {
            $this->assertArrayNotHasKey('legacy', $definition, $name);
            $this->assertArrayHasKey('archetypes', $definition, $name);
        }
    }
}
