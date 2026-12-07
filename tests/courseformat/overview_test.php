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

namespace mod_questionnaire\courseformat;

use core_courseformat\local\overview\overviewfactory;

/**
 * Tests for the questionnaire course overview.
 *
 * @package    mod_questionnaire
 * @category   test
 * @copyright  2026 Mike Churchward (mike.churchward@poetopensource.org)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_questionnaire\courseformat\overview
 */
final class overview_test extends \advanced_testcase {
    #[\Override]
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/questionnaire/classes/local/question/question.php');
        parent::setUpBeforeClass();
    }

    /**
     * Create a questionnaire with the given number of yes/no questions.
     *
     * @param \stdClass $course
     * @param int $numquestions
     * @return \cm_info
     */
    private function create_questionnaire(\stdClass $course, int $numquestions): \cm_info {
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire');
        $questionnaire = $generator->create_questionnaire(['course' => $course->id]);
        for ($i = 1; $i <= $numquestions; $i++) {
            $generator->create_question($questionnaire, [
                'typeid' => QUESYESNO,
                'surveyid' => $questionnaire->surveyid(),
                'name' => 'Q' . $i,
                'content' => 'Question ' . $i,
            ]);
        }
        return get_fast_modinfo($course)->get_cm($questionnaire->coursemodule()->id);
    }

    /**
     * Add a response for a user.
     *
     * @param \cm_info $cm
     * @param int $userid
     * @param string $complete 'y' or 'n'.
     */
    private function add_response(\cm_info $cm, int $userid, string $complete): void {
        global $DB;
        $DB->insert_record('questionnaire_response', (object)[
            'questionnaireid' => $cm->instance,
            'userid' => $userid,
            'submitted' => time(),
            'complete' => $complete,
            'grade' => 0,
        ]);
    }

    /**
     * A student sees whether they have submitted, and no teacher items.
     */
    public function test_student_items(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cm = $this->create_questionnaire($course, 1);
        $this->setUser($student);

        $this->assertNull(overviewfactory::create($cm)->get_actions_overview());
        $items = overviewfactory::create($cm)->get_extra_overview_items();
        $this->assertNull($items['studentwhoresponded']);
        $this->assertFalse($items['responded']->get_value());

        $this->add_response($cm, (int)$student->id, 'n');
        $this->assertFalse(overviewfactory::create($cm)->get_extra_overview_items()['responded']->get_value());

        $this->add_response($cm, (int)$student->id, 'y');
        $this->assertTrue(overviewfactory::create($cm)->get_extra_overview_items()['responded']->get_value());
    }

    /**
     * A teacher sees the number of users who responded, and no submitted status.
     */
    public function test_teacher_items(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $student2 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cm = $this->create_questionnaire($course, 1);
        $this->add_response($cm, (int)$student1->id, 'y');
        $this->add_response($cm, (int)$student1->id, 'n');
        $this->add_response($cm, (int)$student2->id, 'n');
        $this->setUser($teacher);

        $overview = overviewfactory::create($cm);
        $this->assertSame(get_string('viewallxresponses', 'questionnaire', 2), $overview->get_actions_overview()->get_value());
        $items = $overview->get_extra_overview_items();
        $this->assertSame(2, $items['studentwhoresponded']->get_value());
        $this->assertNull($items['responded']);
    }

    /**
     * The overview does not load the questions, so its queries do not grow with the number of questions.
     */
    public function test_reads_do_not_depend_on_questions(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $empty = $this->create_questionnaire($course, 0);
        $full = $this->create_questionnaire($course, 10);
        $this->setUser($teacher);

        $reads = [];
        foreach (['empty' => $empty, 'full' => $full] as $key => $cm) {
            // The first pass fills core caches (such as role capabilities), which differ between Moodle versions.
            for ($pass = 0; $pass < 2; $pass++) {
                $start = $DB->perf_get_reads();
                $overview = overviewfactory::create($cm);
                $overview->get_actions_overview();
                $overview->get_extra_overview_items();
                $reads[$key] = $DB->perf_get_reads() - $start;
            }
        }
        $this->assertSame($reads['empty'], $reads['full']);
    }
}
