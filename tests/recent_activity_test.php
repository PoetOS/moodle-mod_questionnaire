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
 * Unit tests for the questionnaire's recent activity.
 *
 * @package    mod_questionnaire
 * @copyright  2026 Mike Churchward (mike.churchward@poetopensource.org)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_questionnaire;

use mod_questionnaire\local\response\response;

/**
 * Unit tests for the questionnaire's recent activity.
 */
#[\PHPUnit\Framework\Attributes\Group('mod_questionnaire')]
#[\PHPUnit\Framework\Attributes\CoversClass(questionnaire::class)]
final class recent_activity_test extends \advanced_testcase {
    /**
     * In separate groups, staff without access to all groups see responses from members of their groups only.
     */
    public function test_get_recent_mod_activity_separate_groups(): void {
        [$questionnaire, $course, $groups, $students] = $this->make_responses(SEPARATEGROUPS, 'fullname');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $this->getDataGenerator()->create_group_member(['groupid' => $groups['a']->id, 'userid' => $teacher->id]);
        $this->setUser($teacher);

        $activities = $this->get_activities($questionnaire);

        $this->assertSame([(int)$students['a']->id], array_map(fn($activity) => (int)$activity->user->id, $activities));
    }

    /**
     * Make a questionnaire whose responses come from a student in group A, one in group B and one in no group, in that order.
     *
     * @param int $groupmode
     * @param string $respondenttype 'fullname' or 'anonymous'.
     * @return array [questionnaire, course, groups keyed a and b, students keyed a, b and none]
     */
    private function make_responses(int $groupmode, string $respondenttype): array {
        $this->resetAfterTest();
        $this->setAdminUser();
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $questionnaire = $dg->get_plugin_generator('mod_questionnaire')->create_questionnaire([
            'course' => $course->id,
            'groupmode' => $groupmode,
            'respondenttype' => $respondenttype,
        ]);
        $groups = ['a' => $dg->create_group(['courseid' => $course->id]), 'b' => $dg->create_group(['courseid' => $course->id])];
        $students = [];
        foreach (['a', 'b', 'none'] as $key) {
            $students[$key] = $dg->create_and_enrol($course, 'student', ['lastname' => 'Student ' . $key]);
            if (isset($groups[$key])) {
                $dg->create_group_member(['groupid' => $groups[$key]->id, 'userid' => $students[$key]->id]);
            }
            $rid = response::create($questionnaire->id(), $students[$key]->id)->id();
            $questionnaire->responses()->response_commit($rid);
        }
        return [questionnaire::from_instanceid($questionnaire->id()), $course, $groups, $students];
    }

    /**
     * Collect the recent activity of a questionnaire for the current user.
     *
     * @param questionnaire $questionnaire
     * @param int $userid Participant filter (0 for all).
     * @param int $groupid Group filter (0 for all).
     * @return \stdClass[]
     */
    private function get_activities(questionnaire $questionnaire, int $userid = 0, int $groupid = 0): array {
        $activities = [];
        $index = 0;
        questionnaire::get_recent_mod_activity(
            $activities,
            $index,
            0,
            $questionnaire->courseid(),
            $questionnaire->coursemodule()->id,
            $userid,
            $groupid
        );
        return $activities;
    }
}
