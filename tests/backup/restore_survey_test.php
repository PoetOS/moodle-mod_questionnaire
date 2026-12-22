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
 * Backup and restore tests for the survey a restored questionnaire uses.
 *
 * @package    mod_questionnaire
 * @copyright  2026 Mike Churchward (mike.churchward@poetopensource.org)
 * @author     Mike Churchward
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_questionnaire\backup;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Tests which survey a restored questionnaire uses.
 *
 * @group mod_questionnaire
 * @covers \restore_questionnaire_activity_structure_step
 */
final class restore_survey_test extends \advanced_testcase {
    /**
     * A copy of a questionnaire using another course's public survey keeps using that survey.
     */
    public function test_restore_keeps_public_survey(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        [$publicsid, $course, $cm] = $this->make_questionnaire_using_public_survey();
        $this->assertEquals($publicsid, $this->backup_and_restore($course, $cm));
    }

    /**
     * A restored questionnaire whose backup has no survey only points at an existing survey when that survey is public;
     * otherwise it gets an empty survey of its own.
     */
    public function test_restore_does_not_take_over_private_survey(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        [$sid, $course, $cm] = $this->make_questionnaire_using_public_survey();
        $newsid = $this->backup_and_restore($course, $cm, function () use ($DB, $sid) {
            $DB->set_field('questionnaire_survey', 'realm', 'private', ['id' => $sid]);
        });
        $this->assertNotEquals($sid, $newsid);
        $survey = $DB->get_record('questionnaire_survey', ['id' => $newsid], '*', MUST_EXIST);
        $this->assertEquals($course->id, $survey->courseid);
        $this->assertEquals('private', $survey->realm);
        $this->assertEquals(0, $DB->count_records('questionnaire_question', ['surveyid' => $newsid]));
    }

    /**
     * A copy keeps the progress bar setting and the files used in the feedback notes.
     */
    public function test_restore_keeps_progress_bar_and_feedback_notes_files(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $questionnaire = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire')
            ->create_questionnaire(['course' => $course->id, 'progressbar' => 1]);
        $fs = get_file_storage();
        $fs->create_file_from_string([
            'contextid' => $questionnaire->context()->id,
            'component' => 'mod_questionnaire',
            'filearea' => 'feedbacknotes',
            'itemid' => $questionnaire->surveyid(),
            'filepath' => '/',
            'filename' => 'notes.png',
        ], 'Notes image');

        $cm = get_coursemodule_from_instance('questionnaire', $questionnaire->id());
        $newsid = $this->backup_and_restore($course, $cm);

        $this->assertNotEquals($questionnaire->surveyid(), $newsid);
        $new = $DB->get_record('questionnaire', ['sid' => $newsid], '*', MUST_EXIST);
        $this->assertEquals(1, $new->progressbar);
        $context = \context_module::instance(get_coursemodule_from_instance('questionnaire', $new->id)->id);
        $file = $fs->get_file($context->id, 'mod_questionnaire', 'feedbacknotes', $newsid, '/', 'notes.png');
        $this->assertNotFalse($file);
        $this->assertSame('Notes image', $file->get_content());
    }

    /**
     * Survey types for the restore tests.
     *
     * @return array
     */
    public static function realm_provider(): array {
        return [
            'public' => ['public'],
            'template' => ['template'],
        ];
    }

    /**
     * A restore by someone who may not create public or template surveys makes the restored survey private.
     *
     * @dataProvider realm_provider
     * @param string $realm
     */
    public function test_restore_by_teacher_makes_survey_private(string $realm): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        [$course, $cm] = $this->make_questionnaire_with_realm($realm);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $newsid = $this->backup_and_restore($course, $cm, function () use ($teacher) {
            $this->setUser($teacher);
        });

        $this->assertEquals('private', $DB->get_field('questionnaire_survey', 'realm', ['id' => $newsid]));
    }

    /**
     * A restore by someone who may create public and template surveys keeps the survey type.
     *
     * @dataProvider realm_provider
     * @param string $realm
     */
    public function test_restore_by_manager_keeps_realm(string $realm): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        [$course, $cm] = $this->make_questionnaire_with_realm($realm);
        $manager = $this->getDataGenerator()->create_and_enrol($course, 'manager');
        $newsid = $this->backup_and_restore($course, $cm, function () use ($manager) {
            $this->setUser($manager);
        });

        $this->assertEquals($realm, $DB->get_field('questionnaire_survey', 'realm', ['id' => $newsid]));
    }

    /**
     * A survey type that is not known is restored as private.
     */
    public function test_restore_makes_unknown_realm_private(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        [$course, $cm] = $this->make_questionnaire_with_realm('other');
        $newsid = $this->backup_and_restore($course, $cm);

        $this->assertEquals('private', $DB->get_field('questionnaire_survey', 'realm', ['id' => $newsid]));
    }

    /**
     * Make a questionnaire whose own survey has the given type.
     *
     * @param string $realm
     * @return array [the course, the course module of the questionnaire]
     */
    private function make_questionnaire_with_realm(string $realm): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $questionnaire = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire')
            ->create_questionnaire(['course' => $course->id]);
        $DB->set_field('questionnaire_survey', 'realm', $realm, ['id' => $questionnaire->surveyid()]);

        return [$course, get_coursemodule_from_instance('questionnaire', $questionnaire->id())];
    }

    /**
     * Make a public survey in one course and a questionnaire in another course that uses it.
     *
     * @return array [the public survey id, the course using it, the course module of the questionnaire using it]
     */
    private function make_questionnaire_using_public_survey(): array {
        global $DB;

        $generator = $this->getDataGenerator();
        $qgenerator = $generator->get_plugin_generator('mod_questionnaire');
        $owner = $qgenerator->create_questionnaire(['course' => $generator->create_course()->id]);
        $publicsid = $owner->surveyid();
        $DB->set_field('questionnaire_survey', 'realm', 'public', ['id' => $publicsid]);

        $course = $generator->create_course();
        $created = $qgenerator->create_questionnaire(['course' => $course->id]);
        $DB->set_field('questionnaire', 'sid', $publicsid, ['id' => $created->id()]);

        return [$publicsid, $course, get_coursemodule_from_instance('questionnaire', $created->id())];
    }

    /**
     * Back up a questionnaire, run a change between backup and restore, and restore it into its course.
     *
     * @param \stdClass $course
     * @param \stdClass $cm
     * @param callable|null $beforerestore
     * @return int the restored questionnaire's survey id
     */
    private function backup_and_restore(\stdClass $course, \stdClass $cm, ?callable $beforerestore = null): int {
        global $DB, $USER;

        $bc = new \backup_controller(
            \backup::TYPE_1ACTIVITY,
            $cm->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        if ($beforerestore) {
            $beforerestore();
        }

        $rc = new \restore_controller(
            $backupid,
            $course->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_CURRENT_ADDING
        );
        $rc->execute_precheck();
        $rc->execute_plan();
        $rc->destroy();

        $newid = $DB->get_field_sql('SELECT MAX(id) FROM {questionnaire} WHERE course = ?', [$course->id]);
        return (int)$DB->get_field('questionnaire', 'sid', ['id' => $newid]);
    }
}
