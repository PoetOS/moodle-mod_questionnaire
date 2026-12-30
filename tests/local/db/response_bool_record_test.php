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
 * Unit tests for mod_questionnaire\local\db\response_bool_record.
 *
 * @package    mod_questionnaire
 * @copyright  2026 Mike Churchward (mike.churchward@poetopensource.org)
 * @author     Mike Churchward
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_questionnaire\local\db;

/**
 * Unit tests for mod_questionnaire\local\db\response_bool_record.
 *
 * @group mod_questionnaire
 * @covers \mod_questionnaire\local\db\response_bool_record
 */
final class response_bool_record_test extends \advanced_testcase {
    /**
     * get_for_response() returns every yes/no answer for the response.
     */
    public function test_get_for_response(): void {
        global $DB;
        $this->resetAfterTest();
        $rid = 11001;
        $DB->insert_record('questionnaire_response_bool', (object)[
            'responseid' => $rid, 'questionid' => 1, 'choiceid' => 'y',
        ]);
        $DB->insert_record('questionnaire_response_bool', (object)[
            'responseid' => $rid, 'questionid' => 2, 'choiceid' => 'n',
        ]);
        $DB->insert_record('questionnaire_response_bool', (object)[
            'responseid' => 11002, 'questionid' => 1, 'choiceid' => 'y',
        ]);

        $this->assertCount(2, response_bool_record::get_for_response($rid));
        $this->assertCount(0, response_bool_record::get_for_response(99999));
    }

    /**
     * Only 'y' and 'n' pass validation.
     */
    public function test_choiceid_validation(): void {
        $this->resetAfterTest();
        foreach (['y', 'n'] as $value) {
            $record = new response_bool_record(0, (object)['responseid' => 1, 'questionid' => 1, 'choiceid' => $value]);
            $this->assertTrue($record->is_valid(), $value);
        }
        foreach (['x', 'Y', 'yes'] as $value) {
            $record = new response_bool_record(0, (object)['responseid' => 1, 'questionid' => 1, 'choiceid' => $value]);
            $this->assertFalse($record->is_valid(), $value);
            $this->assertArrayHasKey('choiceid', $record->get_errors());
        }

        $this->expectException(\core\invalid_persistent_exception::class);
        (new response_bool_record(0, (object)['responseid' => 1, 'questionid' => 1, 'choiceid' => 'x']))->create();
    }
}
