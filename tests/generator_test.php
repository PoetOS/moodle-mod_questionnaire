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

/**
 * Unit tests for questionnaire_generator_testcase.
 */
#[\PHPUnit\Framework\Attributes\Group('mod_questionnaire')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_questionnaire_generator::class, 'create_questionnaire')]
final class generator_test extends \advanced_testcase {
    /**
     * Test generator create_instance function returns the module record, as core tests expect.
     *
     * @covers \mod_questionnaire_generator::create_instance
     */
    public function test_create_instance(): void {
        global $DB;

        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $this->assertFalse($DB->record_exists('questionnaire', ['course' => $course->id]));

        /** @var \mod_questionnaire_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire');
        $this->assertInstanceOf('mod_questionnaire_generator', $generator);
        $this->assertEquals('questionnaire', $generator->get_modulename());

        $instance = $generator->create_instance(['course' => $course->id]);
        $this->assertInstanceOf(\stdClass::class, $instance);
        $this->assertEquals(1, $DB->count_records('questionnaire'));

        $cm = get_coursemodule_from_instance('questionnaire', $instance->id);
        $this->assertEquals($cm->id, $instance->cmid);
        $this->assertEquals($course->id, $instance->course);
        $this->assertEquals('questionnaire', $cm->modname);
        $this->assertEquals($course->id, $cm->course);

        $survey = $DB->get_record('questionnaire_survey', ['id' => $instance->sid]);
        $this->assertEquals($instance->name, $survey->name);
        $this->assertEquals($instance->name, $survey->title);

        // The core data generator returns the same record.
        $module = $this->getDataGenerator()->create_module('questionnaire', ['course' => $course->id]);
        $this->assertEquals($DB->get_field('questionnaire', 'id', ['id' => $module->id]), $module->id);
        $this->assertEquals(get_coursemodule_from_instance('questionnaire', $module->id)->id, $module->cmid);
    }

    /**
     * Test generator create_questionnaire function returns the questionnaire domain object.
     */
    public function test_create_questionnaire(): void {
        global $DB;

        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        /** @var \mod_questionnaire_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire');

        $questionnaire = $generator->create_questionnaire(['course' => $course->id]);
        $this->assertInstanceOf(\mod_questionnaire\questionnaire::class, $questionnaire);
        $this->assertEquals(1, $DB->count_records('questionnaire'));

        $cm = get_coursemodule_from_instance('questionnaire', $questionnaire->id());
        $this->assertEquals($questionnaire->id(), $cm->instance);
        $this->assertEquals($cm->id, $questionnaire->coursemodule()->id);

        $survey = $DB->get_record('questionnaire_survey', ['id' => $questionnaire->surveyid()]);
        $this->assertEquals($questionnaire->name(), $survey->name);
        $this->assertSame($questionnaire, $generator->questionnaires()[$questionnaire->id()]);
    }

    /**
     * Test generator create_content function.
     *
     * @return void
     * @throws coding_exception
     * @throws dml_exception
     *
     * @covers \mod_questionnaire\generator\
     */
    public function test_create_content(): void {
        global $DB;

        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_questionnaire');
        $questionnaire = $generator->create_questionnaire(['course' => $course->id]);

        $newcontent = [
            'title' => 'New title',
            'email' => 'test@email.com',
            'subtitle' => 'New subtitle',
            'info' => 'New info',
            'thankspage' => 'http://thankurl.com',
            'thankhead' => 'New thank header',
            'thankbody' => 'New thank body',
        ];
        $sid = $generator->create_content($questionnaire, $newcontent);
        $this->assertEquals($sid, $questionnaire->surveyid());
        $survey = $DB->get_record('questionnaire_survey', ['id' => $sid]);
        foreach ($newcontent as $name => $value) {
            $this->assertEquals($survey->{$name}, $value);
        }
    }
}
