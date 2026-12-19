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
     * Named responses are listed one by one, with the respondent and a link to the response.
     */
    public function test_get_recent_mod_activity_named(): void {
        [$questionnaire, $course, , $students] = $this->make_responses(NOGROUPS, 'fullname');
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'teacher'));

        $activities = $this->get_activities($questionnaire);

        $this->assertCount(3, $activities);
        $this->assertSame((int)$students['a']->id, (int)$activities[0]->user->id);
        $this->assertStringContainsString('rid=', $this->print_activity($activities[0], $course));
    }

    /**
     * Without a filter, other users' anonymous responses are only counted, and the count links to the summary.
     */
    public function test_get_recent_mod_activity_anonymous_counts_responses(): void {
        [$questionnaire, $course] = $this->make_responses(NOGROUPS, 'anonymous');
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'teacher'));

        $activities = $this->get_activities($questionnaire);

        $this->assertCount(1, $activities);
        $this->assertSame(3, $activities[0]->anonymouscount);
        $this->assertObjectNotHasProperty('user', $activities[0]);
        $this->assertObjectNotHasProperty('content', $activities[0]);
        $output = $this->print_activity($activities[0], $course);
        $this->assertStringContainsString(get_string('recentanonymousresponses', 'questionnaire', 3), $output);
        $this->assertStringContainsString('action=vall', $output);
        $this->assertStringNotContainsString('rid=', $output);
    }

    /**
     * In separate groups, the anonymous count only includes responses from members of the viewer's groups.
     */
    public function test_get_recent_mod_activity_anonymous_count_separate_groups(): void {
        [$questionnaire, $course, $groups] = $this->make_responses(SEPARATEGROUPS, 'anonymous');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $this->getDataGenerator()->create_group_member(['groupid' => $groups['a']->id, 'userid' => $teacher->id]);
        $this->setUser($teacher);

        $activities = $this->get_activities($questionnaire);

        $this->assertCount(1, $activities);
        $this->assertSame(1, $activities[0]->anonymouscount);
    }

    /**
     * Filtering by a participant or a group never lists other users' anonymous responses.
     */
    public function test_get_recent_mod_activity_anonymous_filters(): void {
        [$questionnaire, $course, $groups, $students] = $this->make_responses(NOGROUPS, 'anonymous');
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));

        $this->assertSame([], $this->get_activities($questionnaire, (int)$students['a']->id));
        $this->assertSame([], $this->get_activities($questionnaire, 0, (int)$groups['a']->id));
    }

    /**
     * A respondent still sees their own anonymous response, filtered or not, but nobody else's.
     */
    public function test_get_recent_mod_activity_anonymous_own_response(): void {
        [$questionnaire, $course, $groups, $students] = $this->make_responses(NOGROUPS, 'anonymous');
        $this->setUser($students['a']);

        foreach ([[0, 0], [(int)$students['a']->id, 0], [0, (int)$groups['a']->id]] as [$userid, $groupid]) {
            $activities = $this->get_activities($questionnaire, $userid, $groupid);
            $this->assertCount(1, $activities);
            $this->assertTrue($activities[0]->anonymous);
            $this->assertObjectNotHasProperty('anonymouscount', $activities[0]);
            $output = $this->print_activity($activities[0], $course);
            $this->assertStringContainsString('(' . get_string('anonymous', 'questionnaire') . ')', $output);
            $this->assertStringContainsString('myreport.php', $output);
            $this->assertStringNotContainsString('Student a', $output);
        }
    }

    /**
     * Print one activity and return the output.
     *
     * @param \stdClass $activity
     * @param \stdClass $course
     * @return string
     */
    private function print_activity(\stdClass $activity, \stdClass $course): string {
        ob_start();
        questionnaire::print_recent_mod_activity($activity, $course->id, '', []);
        return ob_get_clean();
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
