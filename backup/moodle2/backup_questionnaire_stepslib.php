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
 * Define all the backup steps that will be used by the backup_questionnaire_activity_task.
 *
 * Define the complete choice structure for backup, with file and id annotations.
 *
 * @package mod_questionnaire
 * @copyright  2016 Mike Churchward (mike.churchward@poetgroup.org)
 * @author     Mike Churchward
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_questionnaire_activity_structure_step extends backup_activity_structure_step {
    /**
     * Defines the backup structure.
     * @return backup_nested_element
     */
    protected function define_structure() {
        global $DB;
        // To know if we are including userinfo.
        $userinfo = $this->get_setting_value('userinfo');

        // Define each element separated.
        $questionnaire = new backup_nested_element('questionnaire', ['id'], [
            'course',
            'name',
            'intro',
            'introformat',
            'qtype',
            'respondenttype',
            'respeligible',
            'respview',
            'notifications',
            'opendate',
            'closedate',
            'resume',
            'navigate',
            'grade',
            'sid',
            'timemodified',
            'completionsubmit',
            'autonum',
            'progressbar',
            'removeafter',
        ]);

        $surveys = new backup_nested_element('surveys');

        $survey = new backup_nested_element('survey', ['id'], [
            'name',
            'courseid',
            'realm',
            'status',
            'title',
            'email',
            'subtitle',
            'info',
            'infotrust',
            'theme',
            'thankspage',
            'thankhead',
            'thankbody',
            'thankbodytrust',
            'feedbacksections',
            'feedbacknotes',
            'feedbacknotestrust',
            'feedbackscores',
            'charttype',
        ]);

        $questions = new backup_nested_element('questions');

        $question = new backup_nested_element('question', ['id'], [
            'surveyid',
            'name',
            'typeid',
            'resultid',
            'length',
            'precise',
            'position',
            'content',
            'contenttrust',
            'required',
            'deleted',
            'extradata',
        ]);

        $questchoices = new backup_nested_element('quest_choices');

        $questchoice = new backup_nested_element('quest_choice', ['id'], ['questionid', 'content', 'value']);

        $questdependencies = new backup_nested_element('quest_dependencies');

        $questdependency = new backup_nested_element('quest_dependency', ['id'], [
            'dependquestionid',
            'dependchoiceid',
            'dependlogic',
            'questionid',
            'surveyid',
            'dependandor',
        ]);

        $fbsections = new backup_nested_element('fb_sections');

        $fbsection = new backup_nested_element('fb_section', ['id'], [
            'surveyid',
            'section',
            'scorecalculation',
            'sectionlabel',
            'sectionheading',
            'sectionheadingformat',
            'sectionheadingtrust',
        ]);

        $feedbacks = new backup_nested_element('feedbacks');

        $feedback = new backup_nested_element('feedback', ['id'], [
            'sectionid',
            'feedbacklabel',
            'feedbacktext',
            'feedbacktextformat',
            'feedbacktexttrust',
            'minscore',
            'maxscore',
        ]);

        $responses = new backup_nested_element('responses');

        $response = new backup_nested_element('response', ['id'], [
            'questionnaireid',
            'submitted',
            'complete',
            'grade',
            'userid',
        ]);

        $responsebools = new backup_nested_element('response_bools');

        $responsebool = new backup_nested_element('response_bool', ['id'], ['responseid', 'questionid', 'choiceid']);

        $responsedates = new backup_nested_element('response_dates');

        $responsedate = new backup_nested_element('response_date', ['id'], ['responseid', 'questionid', 'response']);

        $responsefiles = new backup_nested_element('response_files');

        $responsefile = new backup_nested_element('response_file', ['id'], ['responseid', 'questionid', 'fileid']);

        $responsemultiples = new backup_nested_element('response_multiples');

        $responsemultiple = new backup_nested_element('response_multiple', ['id'], [
            'responseid',
            'questionid',
            'choiceid',
        ]);

        $responseothers = new backup_nested_element('response_others');

        $responseother = new backup_nested_element('response_other', ['id'], [
            'responseid',
            'questionid',
            'choiceid',
            'response',
        ]);

        $responseranks = new backup_nested_element('response_ranks');

        $responserank = new backup_nested_element('response_rank', ['id'], [
            'responseid',
            'questionid',
            'choiceid',
            'rankvalue',
        ]);

        $responsesingles = new backup_nested_element('response_singles');

        $responsesingle = new backup_nested_element('response_single', ['id'], [
            'responseid',
            'questionid',
            'choiceid',
        ]);

        $responsetexts = new backup_nested_element('response_texts');

        $responsetext = new backup_nested_element('response_text', ['id'], ['responseid', 'questionid', 'response']);

        // Build the tree.
        $questionnaire->add_child($surveys);
        $surveys->add_child($survey);

        $survey->add_child($questions);
        $questions->add_child($question);

        $question->add_child($questchoices);
        $questchoices->add_child($questchoice);

        $question->add_child($questdependencies);
        $questdependencies->add_child($questdependency);

        $survey->add_child($fbsections);
        $fbsections->add_child($fbsection);

        $fbsection->add_child($feedbacks);
        $feedbacks->add_child($feedback);

        $questionnaire->add_child($responses);
        $responses->add_child($response);

        $response->add_child($responsebools);
        $responsebools->add_child($responsebool);

        $response->add_child($responsedates);
        $responsedates->add_child($responsedate);

        $response->add_child($responsefiles);
        $responsefiles->add_child($responsefile);

        $response->add_child($responsemultiples);
        $responsemultiples->add_child($responsemultiple);

        $response->add_child($responseothers);
        $responseothers->add_child($responseother);

        $response->add_child($responseranks);
        $responseranks->add_child($responserank);

        $response->add_child($responsesingles);
        $responsesingles->add_child($responsesingle);

        $response->add_child($responsetexts);
        $responsetexts->add_child($responsetext);

        // Define sources.
        $questionnaire->set_source_table('questionnaire', ['id' => backup::VAR_ACTIVITYID]);

        // Is current questionnaire based on a public questionnaire?
        $qid = $this->task->get_activityid();
        $currentquestionnaire = $DB->get_record("questionnaire", ["id" => $qid]);
        $currentsurvey = $DB->get_record("questionnaire_survey", ["id" => $currentquestionnaire->sid]);
        $haspublic = false;
        if ($currentsurvey->realm == 'public' && $currentsurvey->courseid != $currentquestionnaire->course) {
            $haspublic = true;
        }

        // If current questionnaire is based on a public one, do not include survey nor questions in backup.
        if (!$haspublic) {
            $survey->set_source_table('questionnaire_survey', ['id' => '../../sid']);
            $question->set_source_table('questionnaire_question', ['surveyid' => backup::VAR_PARENTID]);
            $fbsection->set_source_table('questionnaire_fb_sections', ['surveyid' => backup::VAR_PARENTID]);
            $feedback->set_source_table('questionnaire_feedback', ['sectionid' => backup::VAR_PARENTID]);
            $questchoice->set_source_table('questionnaire_quest_choice', ['questionid' => backup::VAR_PARENTID], 'id ASC');
            $questdependency->set_source_table('questionnaire_dependency', ['questionid' => backup::VAR_PARENTID]);

            // All the rest of elements only happen if we are including user info.
            if ($userinfo) {
                $response->set_source_table('questionnaire_response', ['questionnaireid' => backup::VAR_PARENTID]);
                $responsebool->set_source_table('questionnaire_response_bool', ['responseid' => backup::VAR_PARENTID]);
                $responsedate->set_source_table('questionnaire_response_date', ['responseid' => backup::VAR_PARENTID]);
                $responsefile->set_source_table('questionnaire_response_file', ['responseid' => backup::VAR_PARENTID]);
                $responsefile->annotate_files('mod_questionnaire', 'response_file', null);
                $responsemultiple->set_source_table('questionnaire_resp_multiple', ['responseid' => backup::VAR_PARENTID]);
                $responseother->set_source_table('questionnaire_response_other', ['responseid' => backup::VAR_PARENTID]);
                $responserank->set_source_table('questionnaire_response_rank', ['responseid' => backup::VAR_PARENTID]);
                $responsesingle->set_source_table('questionnaire_resp_single', ['responseid' => backup::VAR_PARENTID]);
                $responsetext->set_source_table('questionnaire_response_text', ['responseid' => backup::VAR_PARENTID]);
            }

            // Define id annotations.
            $response->annotate_ids('user', 'userid');
        }
        // Define file annotations.
        $questionnaire->annotate_files('mod_questionnaire', 'intro', null); // This file area hasn't itemid.

        $survey->annotate_files('mod_questionnaire', 'info', 'id'); // By survey->id.
        $survey->annotate_files('mod_questionnaire', 'thankbody', 'id'); // By survey->id.
        $survey->annotate_files('mod_questionnaire', 'feedbacknotes', 'id'); // By survey->id.

        $question->annotate_files('mod_questionnaire', 'question', 'id'); // By question->id.

        $fbsection->annotate_files('mod_questionnaire', 'sectionheading', 'id'); // By feedback->id.
        $feedback->annotate_files('mod_questionnaire', 'feedback', 'id'); // By feedback->id.

        // Return the root element, wrapped into standard activity structure.
        return $this->prepare_activity_structure($questionnaire);
    }
}
