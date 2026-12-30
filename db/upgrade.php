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
 * The file containing the upgrade functions.
 * @package mod_questionnaire
 * @copyright  2016 Mike Churchward (mike.churchward@poetopensource.org)
 * @author     Mike Churchward
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/upgradelib.php');

/**
 * The module upgrade function.
 * @param int $oldversion
 * @return bool
 */
function xmldb_questionnaire_upgrade($oldversion = 0) {
    global $DB;

    $dbman = $DB->get_manager(); // Loads ddl manager and xmldb classes.

    if ($oldversion < 2018050106) {
        // Upgrading from a version older than 3.5.1 needs an earlier release of the plugin first.
        throw new moodle_exception('upgradetooold', 'questionnaire', '', '3.5.1');
        // This savepoint is never reached: the exception above stops the upgrade.
        // It is here only because the CI savepoint check needs one in every step (core does the same).
        upgrade_mod_savepoint(true, 2018050106, 'questionnaire');
    }

    if ($oldversion < 2018110103) {
        // Define field id to be added to questionnaire_question.
        $table = new xmldb_table('questionnaire_question');
        $field = new xmldb_field('extradata', XMLDB_TYPE_TEXT, null, null, null, null, null, 'deleted');

        // Conditionally launch add field id.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Need to move rank named degree choices to the new field.
        \mod_questionnaire\local\question\rate::move_all_nameddegree_choices();

        // Questionnaire savepoint reached.
        upgrade_mod_savepoint(true, 2018110103, 'questionnaire');
    }

    if ($oldversion < 2020011507) {
        // This operation might take a while. Cancel PHP timeouts for this.
        \core_php_time_limit::raise();

        // Making the database tables standard across the board.
        $table = new xmldb_table('questionnaire');
        $field1 = new xmldb_field('course', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $field2 = new xmldb_field('sid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        // Changing fields that are used in indexes and keys generates errors (sometimes). Drop all foreign keys and indexes first;
        // recreate them after. And, the might be a key or an index, so drop both and fix after.
        $key1 = new xmldb_key('course', XMLDB_KEY_FOREIGN, ['course'], 'course', ['id']);
        $dbman->drop_key($table, $key1);
        $index1 = new xmldb_index('course', XMLDB_INDEX_NOTUNIQUE, ['course']);
        if ($dbman->index_exists($table, $index1)) {
            $dbman->drop_index($table, $index1);
        }
        $key2 = new xmldb_key('sid', XMLDB_KEY_FOREIGN, ['sid'], 'questionnaire_survey', ['id']);
        $dbman->drop_key($table, $key2);
        $index2 = new xmldb_index('sid', XMLDB_INDEX_NOTUNIQUE, ['sid']);
        if ($dbman->index_exists($table, $index2)) {
            $dbman->drop_index($table, $index2);
        }
        $index3 = new xmldb_index('respview', XMLDB_INDEX_NOTUNIQUE, ['resp_view']);
        if ($dbman->index_exists($table, $index3)) {
            $dbman->drop_index($table, $index3);
        }
        $dbman->change_field_type($table, $field1);
        $dbman->change_field_type($table, $field2);
        $dbman->add_key($table, $key1);
        $dbman->add_key($table, $key2);
        $dbman->add_index($table, $index3);

        $table = new xmldb_table('questionnaire_survey');
        $index = new xmldb_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }
        $key = new xmldb_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $dbman->drop_key($table, $key);
        $dbman->add_key($table, $key);

        $table = new xmldb_table('questionnaire_question');
        $field = new xmldb_field('surveyid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $index = new xmldb_index('quest_question_sididx', XMLDB_INDEX_NOTUNIQUE, ['surveyid', 'deleted']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }
        $dbman->change_field_type($table, $field);
        $dbman->add_index($table, $index);
        $field = new xmldb_field('length', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $dbman->change_field_type($table, $field);
        $field = new xmldb_field('precise', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $dbman->change_field_type($table, $field);

        $table = new xmldb_table('questionnaire_quest_choice');
        $index = new xmldb_index('questionid', XMLDB_INDEX_NOTUNIQUE, ['question_id']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }
        $key = new xmldb_key('questionid', XMLDB_KEY_FOREIGN, ['question_id'], 'questionnaire_question', ['id']);
        $dbman->drop_key($table, $key);
        $dbman->add_key($table, $key);

        $table = new xmldb_table('questionnaire_response');
        $index = new xmldb_index('questionnaireid', XMLDB_INDEX_NOTUNIQUE, ['questionnaireid']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }
        $key = new xmldb_key('questionnaireid', XMLDB_KEY_FOREIGN, ['questionnaireid'], 'questionnaire', ['id']);
        $dbman->drop_key($table, $key);
        $dbman->add_key($table, $key);

        // Postgres and MSSQL have a bug that impacts changing fields with a sequence defined (see bug MDL-68799), so don't change
        // this for Postgres or MSSQL.
        if (($DB->get_dbfamily() !== 'postgres') && ($DB->get_dbfamily() !== 'mssql')) {
            $idfield = new xmldb_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);

            $table = new xmldb_table('questionnaire_response_bool');
            $dbman->change_field_type($table, $idfield);

            $table = new xmldb_table('questionnaire_response_date');
            $dbman->change_field_type($table, $idfield);

            $table = new xmldb_table('questionnaire_response_other');
            $dbman->change_field_type($table, $idfield);

            $table = new xmldb_table('questionnaire_response_rank');
            $dbman->change_field_type($table, $idfield);

            $table = new xmldb_table('questionnaire_resp_single');
            $dbman->change_field_type($table, $idfield);

            $table = new xmldb_table('questionnaire_response_text');
            $dbman->change_field_type($table, $idfield);

            $table = new xmldb_table('questionnaire_fb_sections');
            $dbman->change_field_type($table, $idfield);

            $table = new xmldb_table('questionnaire_feedback');
            $dbman->change_field_type($table, $idfield);
        }

        $table = new xmldb_table('questionnaire_response_rank');
        $field = new xmldb_field('rankvalue', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $dbman->change_field_type($table, $field);

        $table = new xmldb_table('questionnaire_fb_sections');
        $field = new xmldb_field('surveyid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $key = new xmldb_key('surveyid', XMLDB_KEY_FOREIGN, ['surveyid'], 'questionnaire_survey', ['id']);
        $dbman->drop_key($table, $key);
        $dbman->change_field_type($table, $field);
        $dbman->add_key($table, $key);

        $table = new xmldb_table('questionnaire_feedback');
        $field = new xmldb_field('sectionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $key = new xmldb_key('sectionid', XMLDB_KEY_FOREIGN, ['sectionid'], 'questionnaire_fb_sections', ['id']);
        $dbman->drop_key($table, $key);
        $dbman->change_field_type($table, $field);
        $dbman->add_key($table, $key);

        $table = new xmldb_table('questionnaire_survey');
        $field = new xmldb_field('feedbacksections', XMLDB_TYPE_INTEGER, '2', null, null, null, '0');
        $dbman->change_field_type($table, $field);

        $table = new xmldb_table('questionnaire_dependency');
        $index = new xmldb_index('questionid', XMLDB_INDEX_NOTUNIQUE, ['questionid']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }
        $key = new xmldb_key('questionid', XMLDB_KEY_FOREIGN, ['questionid'], 'questionnaire_question', ['id']);
        $dbman->drop_key($table, $key);
        $dbman->add_key($table, $key);
        $key = new xmldb_key('surveyid', XMLDB_KEY_FOREIGN, ['surveyid'], 'questionnaire_survey', ['id']);
        $dbman->add_key($table, $key);

        // Questionnaire savepoint reached.
        upgrade_mod_savepoint(true, 2020011507, 'questionnaire');
    }

    if ($oldversion < 2020062301) {
        // Add show progress bar setting.
        $table = new xmldb_table('questionnaire');
        $field = new xmldb_field('progressbar', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, 0, 'autonum');

        // Conditionally launch add field.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Questionnaire savepoint reached.
        upgrade_mod_savepoint(true, 2020062301, 'questionnaire');
    }

    if ($oldversion < 2022092200) {
        // Add new slider question type.
        $exist = $DB->record_exists('questionnaire_question_type', ['typeid' => 11]);
        if (!$exist) {
            $questiontype = new stdClass();
            $questiontype->typeid = 11;
            $questiontype->type = 'Slider';
            $questiontype->has_choices = 'n';
            $questiontype->response_table = 'response_text';
            $DB->insert_record('questionnaire_question_type', $questiontype);
        }
        upgrade_mod_savepoint(true, 2022092200, 'questionnaire');
    }

    if ($oldversion < 2022121600.02) {
        // Upgrade for downloadoptions - useridentityfields setting.
        upgrade_mod_savepoint(true, 2022121600.02, 'questionnaire');
    }

    if ($oldversion < 2022121601.01) {
        // Add removeafter fields.
        $table = new xmldb_table('questionnaire');
        $field = new xmldb_field('removeafter', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'progressbar');

        // Conditionally launch add field.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Questionnaire savepoint reached.
        upgrade_mod_savepoint(true, 2022121601.01, 'questionnaire');
    }

    if ($oldversion < 2025041400.02) {
        $table = new xmldb_table('questionnaire_question');
        $index = new xmldb_index('quest_question_sididx', XMLDB_INDEX_NOTUNIQUE, ['surveyid', 'deleted']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }
        $field = new xmldb_field('deleted', XMLDB_TYPE_CHAR, '10', XMLDB_UNSIGNED, null, null, null, 'required');
        if ($dbman->field_exists($table, $field)) {
            $dbman->change_field_type($table, $field);
        }
        unset($field);

        $field = new xmldb_field('deleted', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, null, null, null, 'required');
        if ($dbman->field_exists($table, $field)) {
            // Instead of updating all 'deleted' = 'y' to a timestamp (which could be slow on large tables),
            // simply delete those records, as they were not restorable before this upgrade.
            $DB->delete_records('questionnaire_question', ['deleted' => 'y']);
            // Optionally, clear 'deleted' = 'n' to null if required by new logic.
            $DB->set_field('questionnaire_question', 'deleted', null, ['deleted' => 'n']);
            $dbman->change_field_type($table, $field);
        }
        unset($field);
        // Questionnaire savepoint reached.
        upgrade_mod_savepoint(true, 2025041400.02, 'questionnaire');
    }

    if ($oldversion < 2025041400.03) {
        $questiontype = new stdClass();
        $questiontype->typeid = 12;
        $questiontype->type = 'File';
        $questiontype->has_choices = 'n';
        $questiontype->response_table = 'response_file';
        if (!$DB->record_exists('questionnaire_question_type', ['typeid' => 12])) {
            $id = $DB->insert_record('questionnaire_question_type', $questiontype);
        }

        // Define table questionnaire_response_file to be created.
        $table = new xmldb_table('questionnaire_response_file');

        // Adding fields to table questionnaire_response_file.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('response_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('question_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('fileid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);

        // Adding keys to table questionnaire_response_file.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('file_fk', XMLDB_KEY_FOREIGN, ['fileid'], 'files', ['id']);

        // Adding indexes to table questionnaire_response_file.
        $table->add_index('response_question', XMLDB_INDEX_NOTUNIQUE, ['response_id', 'question_id']);

        // Conditionally launch create table for questionnaire_response_file.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Questionnaire savepoint reached.
        upgrade_mod_savepoint(true, 2025041400.03, 'questionnaire');
    }

    if ($oldversion < 2025111100.01) {
        // Setup table for renaming fields.
        $table = new xmldb_table('questionnaire');

        // Rename field resp_eligible on table questionnaire to respeligible.
        $field = new xmldb_field('resp_eligible', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, 'all', 'respondenttype');
        // Launch rename field respeligible.
        $dbman->rename_field($table, $field, 'respeligible');
        // Define index respview (not unique) to be dropped form questionnaire.
        $index = new xmldb_index('respview', XMLDB_INDEX_NOTUNIQUE, ['resp_view']);
        // Conditionally launch drop index respview.
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Rename field resp_view on table questionnaire to respview.
        $field = new xmldb_field('resp_view', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0', 'respeligible');
        // Launch rename field resp_view.
        $dbman->rename_field($table, $field, 'respview');
        // Define index respview (not unique) to be added to questionnaire.
        $index = new xmldb_index('respview', XMLDB_INDEX_NOTUNIQUE, ['respview']);
        // Conditionally launch add index respview.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Setup table for renaming fields.
        $table = new xmldb_table('questionnaire_survey');

        // Rename field thanks_page on table questionnaire_survey to thankspage.
        $field = new xmldb_field('thanks_page', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'theme');
        // Launch rename field thankspage.
        $dbman->rename_field($table, $field, 'thankspage');

        // Rename field thanks_page on table questionnaire_survey to thankspage.
        $field = new xmldb_field('thank_head', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'thankspage');
        // Launch rename field thank_head.
        $dbman->rename_field($table, $field, 'thankhead');

        // Rename field thank_body on table questionnaire_survey to thankbody.
        $field = new xmldb_field('thank_body', XMLDB_TYPE_TEXT, null, null, null, null, null, 'thankhead');
        // Launch rename field thank_body.
        $dbman->rename_field($table, $field, 'thankbody');

        // Rename field chart_type on table questionnaire_survey to charttype.
        $field = new xmldb_field('chart_type', XMLDB_TYPE_CHAR, '64', null, null, null, null, 'feedbackscores');
        // Launch rename field chart_type.
        $dbman->rename_field($table, $field, 'charttype');

        // Questionnaire savepoint reached.
        upgrade_mod_savepoint(true, 2025111100.01, 'questionnaire');
    }

    if ($oldversion < 2025111100.02) {
        $table = new xmldb_table('questionnaire_question');

        // Rename the field from type_id to typeid.
        $field = new xmldb_field('type_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        if ($dbman->field_exists($table, 'type_id')) {
            $dbman->rename_field($table, $field, 'typeid');
        }

        // Rename the field from result_id to resultid.
        $field = new xmldb_field('result_id', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        if ($dbman->field_exists($table, 'result_id')) {
            $dbman->rename_field($table, $field, 'resultid');
        }

        upgrade_mod_savepoint(true, 2025111100.02, 'questionnaire');
    }

    if ($oldversion < 2025111100.03) {
        $table = new xmldb_table('questionnaire_question_type');

        // Rename field has_choices on table questionnaire_question_type to haschoices.
        if ($dbman->field_exists($table, 'has_choices')) {
            $field = new xmldb_field('has_choices', XMLDB_TYPE_CHAR, '1', null, XMLDB_NOTNULL, null, 'y', 'type');
            $dbman->rename_field($table, $field, 'haschoices');
        }

        // Rename field response_table on table questionnaire_question_type to responsetable.
        if ($dbman->field_exists($table, 'response_table')) {
            $field = new xmldb_field('response_table', XMLDB_TYPE_CHAR, '32', null, null, null, null, 'haschoices');
            $dbman->rename_field($table, $field, 'responsetable');
        }

        upgrade_mod_savepoint(true, 2025111100.03, 'questionnaire');
    }

    if ($oldversion < 2025111100.04) {
        // Rename field question_id on table questionnaire_quest_choice to questionid.
        $table = new xmldb_table('questionnaire_quest_choice');
        if ($dbman->field_exists($table, 'question_id')) {
            // Launch drop key questionid.
            $key = new xmldb_key('questionid', XMLDB_KEY_FOREIGN, ['question_id'], 'questionnaire_question', ['id']);
            $dbman->drop_key($table, $key);

            $field = new xmldb_field('question_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $dbman->rename_field($table, $field, 'questionid');

            // Launch add key questionid.
            $key = new xmldb_key('questionid', XMLDB_KEY_FOREIGN, ['questionid'], 'questionnaire_question', ['id']);
            $dbman->add_key($table, $key);
        }

        upgrade_mod_savepoint(true, 2025111100.04, 'questionnaire');
    }

    if ($oldversion < 2025111100.05) {
        // Rename underscore fields and appropriate indeces.

        // Update questionnaire_response_bool table.
        $table = new xmldb_table('questionnaire_response_bool');

        // Define index response_question (not unique) to be dropped form questionnaire_response_bool.
        $index = new xmldb_index('response_question', XMLDB_INDEX_NOTUNIQUE, ['response_id', 'question_id']);
        // Conditionally launch drop index response_question.
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }
        // Rename field response_id on table questionnaire_response_bool to responseid.
        $field = new xmldb_field('response_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'id');
        if ($dbman->field_exists($table, 'response_id')) {
            // Launch rename field response_id.
            $dbman->rename_field($table, $field, 'responseid');
        }

        // Rename field question_id on table questionnaire_response_bool to questionid.
        $field = new xmldb_field('question_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'responseid');
        if ($dbman->field_exists($table, 'question_id')) {
            // Launch rename field question_id.
            $dbman->rename_field($table, $field, 'questionid');
        }

        // Rename field choice_id on table questionnaire_response_bool to choiceid.
        $field = new xmldb_field('choice_id', XMLDB_TYPE_CHAR, '1', null, XMLDB_NOTNULL, null, 'y', 'questionid');
        if ($dbman->field_exists($table, 'choice_id')) {
            // Launch rename field choice_id.
            $dbman->rename_field($table, $field, 'choiceid');
        }

        // Define index response_question (not unique) to be added to questionnaire_response_bool.
        $index = new xmldb_index('response_question', XMLDB_INDEX_NOTUNIQUE, ['responseid', 'questionid']);
        // Conditionally launch add index response_question.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Update questionnaire_response_date table.
        $table = new xmldb_table('questionnaire_response_date');

        // Define index response_question (not unique) to be dropped form questionnaire_response_date.
        $index = new xmldb_index('response_question', XMLDB_INDEX_NOTUNIQUE, ['response_id', 'question_id']);
        // Conditionally launch drop index response_question.
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Rename field response_id on table questionnaire_response_bool to responseid.
        $field = new xmldb_field('response_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'id');
        if ($dbman->field_exists($table, 'response_id')) {
            // Launch rename field response_id.
            $dbman->rename_field($table, $field, 'responseid');
        }

        // Rename field question_id on table questionnaire_response_bool to questionid.
        $field = new xmldb_field('question_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'responseid');
        if ($dbman->field_exists($table, 'question_id')) {
            // Launch rename field question_id.
            $dbman->rename_field($table, $field, 'questionid');
        }

        // Define index response_question (not unique) to be added to questionnaire_response_date.
        $index = new xmldb_index('response_question', XMLDB_INDEX_NOTUNIQUE, ['responseid', 'questionid']);
        // Conditionally launch add index response_question.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Rename field response_id on table questionnaire_resp_multiple to responseid.
        $table = new xmldb_table('questionnaire_resp_multiple');

        // Define index response_question (not unique) to be dropped form questionnaire_resp_multiple.
        $index = new xmldb_index('response_question', XMLDB_INDEX_NOTUNIQUE, ['response_id', 'question_id', 'choice_id']);
        // Conditionally launch drop index response_question.
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Launch rename field response_id.
        $field = new xmldb_field('response_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'id');
        if ($dbman->field_exists($table, 'response_id')) {
            $dbman->rename_field($table, $field, 'responseid');
        }

        // Launch rename field question_id.
        $field = new xmldb_field('question_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'responseid');
        if ($dbman->field_exists($table, 'question_id')) {
            $dbman->rename_field($table, $field, 'questionid');
        }

        // Launch rename field choice_id.
        $field = new xmldb_field('choice_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'questionid');
        if ($dbman->field_exists($table, 'choice_id')) {
            $dbman->rename_field($table, $field, 'choiceid');
        }

        // Define index response_question (not unique) to be added to questionnaire_resp_multiple.
        $index = new xmldb_index('response_question', XMLDB_INDEX_NOTUNIQUE, ['responseid', 'questionid', 'choiceid']);
        // Conditionally launch add index response_question.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Rename field response_id on table questionnaire_response_other to responseid.
        $table = new xmldb_table('questionnaire_response_other');

        // Define index response_question (not unique) to be dropped form questionnaire_response_other.
        $index = new xmldb_index('response_question', XMLDB_INDEX_NOTUNIQUE, ['response_id', 'question_id', 'choice_id']);
        // Conditionally launch drop index response_question.
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Launch rename field response_id.
        $field = new xmldb_field('response_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'id');
        if ($dbman->field_exists($table, 'response_id')) {
            $dbman->rename_field($table, $field, 'responseid');
        }

        // Launch rename field question_id.
        $field = new xmldb_field('question_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'responseid');
        if ($dbman->field_exists($table, 'question_id')) {
            $dbman->rename_field($table, $field, 'questionid');
        }

        // Launch rename field choice_id.
        $field = new xmldb_field('choice_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'questionid');
        if ($dbman->field_exists($table, 'choice_id')) {
            $dbman->rename_field($table, $field, 'choiceid');
        }

        // Define index response_question (not unique) to be added to questionnaire_response_other.
        $index = new xmldb_index('response_question', XMLDB_INDEX_NOTUNIQUE, ['responseid', 'questionid', 'choiceid']);
        // Conditionally launch add index response_question.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Rename field response_id on table questionnaire_response_rank to responseid.
        $table = new xmldb_table('questionnaire_response_rank');

        // Define index response_question (not unique) to be dropped form questionnaire_response_rank.
        $index = new xmldb_index('response_question', XMLDB_INDEX_NOTUNIQUE, ['response_id', 'question_id', 'choice_id']);
        // Conditionally launch drop index response_question.
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Launch rename field response_id.
        $field = new xmldb_field('response_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'id');
        if ($dbman->field_exists($table, 'response_id')) {
            $dbman->rename_field($table, $field, 'responseid');
        }

        // Launch rename field question_id.
        $field = new xmldb_field('question_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'responseid');
        if ($dbman->field_exists($table, 'question_id')) {
            $dbman->rename_field($table, $field, 'questionid');
        }

        // Launch rename field choice_id.
        $field = new xmldb_field('choice_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'questionid');
        if ($dbman->field_exists($table, 'choice_id')) {
            $dbman->rename_field($table, $field, 'choiceid');
        }

        // Define index response_question (not unique) to be added to questionnaire_resp_multiple.
        $index = new xmldb_index('response_question', XMLDB_INDEX_NOTUNIQUE, ['responseid', 'questionid', 'choiceid']);
        // Conditionally launch add index response_question.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Update questionnaire_resp_single table.
        $table = new xmldb_table('questionnaire_resp_single');

        // Define index response_question (not unique) to be dropped form questionnaire_resp_single.
        $index = new xmldb_index('response_question', XMLDB_INDEX_NOTUNIQUE, ['response_id', 'question_id']);
        // Conditionally launch drop index response_question.
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Rename field response_id on table questionnaire_response_bool to responseid.
        $field = new xmldb_field('response_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'id');
        if ($dbman->field_exists($table, 'response_id')) {
            // Launch rename field response_id.
            $dbman->rename_field($table, $field, 'responseid');
        }

        // Rename field question_id on table questionnaire_response_bool to questionid.
        $field = new xmldb_field('question_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'responseid');
        if ($dbman->field_exists($table, 'question_id')) {
            // Launch rename field question_id.
            $dbman->rename_field($table, $field, 'questionid');
        }

        // Launch rename field choice_id.
        $field = new xmldb_field('choice_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'questionid');
        if ($dbman->field_exists($table, 'choice_id')) {
            $dbman->rename_field($table, $field, 'choiceid');
        }

        // Define index response_question (not unique) to be added to questionnaire_resp_single.
        $index = new xmldb_index('response_question', XMLDB_INDEX_NOTUNIQUE, ['responseid', 'questionid']);
        // Conditionally launch add index response_question.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Rename field response_id on table questionnaire_response_text to responseid.
        $table = new xmldb_table('questionnaire_response_text');

        // Define index response_question (not unique) to be dropped form questionnaire_response_text.
        $index = new xmldb_index('response_question', XMLDB_INDEX_NOTUNIQUE, ['response_id', 'question_id']);
        // Conditionally launch drop index response_question.
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Launch rename field response_id.
        $field = new xmldb_field('response_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'id');
        if ($dbman->field_exists($table, 'response_id')) {
            $dbman->rename_field($table, $field, 'responseid');
        }

        // Launch rename field question_id.
        $field = new xmldb_field('question_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'responseid');
        if ($dbman->field_exists($table, 'question_id')) {
            $dbman->rename_field($table, $field, 'questionid');
        }

        // Define index response_question (not unique) to be added to questionnaire_response_text.
        $index = new xmldb_index('response_question', XMLDB_INDEX_NOTUNIQUE, ['responseid', 'questionid']);
        // Conditionally launch add index response_question.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Update questionnaire_response_file table.
        $table = new xmldb_table('questionnaire_response_file');

        // Define index response_question (not unique) to be dropped form questionnaire_response_file.
        $index = new xmldb_index('response_question', XMLDB_INDEX_NOTUNIQUE, ['response_id', 'question_id']);
        // Conditionally launch drop index response_question.
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Rename field response_id on table questionnaire_response_bool to responseid.
        $field = new xmldb_field('response_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'id');
        if ($dbman->field_exists($table, 'response_id')) {
            // Launch rename field response_id.
            $dbman->rename_field($table, $field, 'responseid');
        }

        // Rename field question_id on table questionnaire_response_bool to questionid.
        $field = new xmldb_field('question_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'responseid');
        if ($dbman->field_exists($table, 'question_id')) {
            // Launch rename field question_id.
            $dbman->rename_field($table, $field, 'questionid');
        }

        // Define index response_question (not unique) to be added to questionnaire_response_file.
        $index = new xmldb_index('response_question', XMLDB_INDEX_NOTUNIQUE, ['responseid', 'questionid']);
        // Conditionally launch add index response_question.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_mod_savepoint(true, 2025111100.05, 'questionnaire');
    }

    if ($oldversion < 2026113100.01) {
        // Store the question recycle-bin duration under the plugin's own config.
        questionnaire_upgrade_move_question_deletion_duration();
        upgrade_mod_savepoint(true, 2026113100.01, 'questionnaire');
    }

    if ($oldversion < 2026113100.03) {
        // Add a trust flag for each staff-authored text field, so it is only shown unfiltered when trusted.
        $previous = [
            'infotrust' => 'info',
            'thankbodytrust' => 'thankbody',
            'feedbacknotestrust' => 'feedbacknotes',
            'contenttrust' => 'content',
            'sectionheadingtrust' => 'sectionheadingformat',
            'feedbacktexttrust' => 'feedbacktextformat',
        ];
        foreach (questionnaire_upgrade_trust_fields() as $tablename => $fields) {
            $table = new xmldb_table($tablename);
            foreach ($fields as $trustfield) {
                $previousfield = $previous[$trustfield];
                $field = new xmldb_field($trustfield, XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0', $previousfield);
                if (!$dbman->field_exists($table, $field)) {
                    $dbman->add_field($table, $field);
                }
            }
        }
        questionnaire_upgrade_trust_existing_content();
        upgrade_mod_savepoint(true, 2026113100.03, 'questionnaire');
    }

    if ($oldversion < 2026113102.01) {
        // Remove answers saved without a response; they cannot be traced back to anyone.
        questionnaire_upgrade_delete_unowned_answers();
        upgrade_mod_savepoint(true, 2026113102.01, 'questionnaire');
    }

    if ($oldversion < 2026113102.02) {
        // Remove questions saved without a type when a questionnaire was created from a template or a copy.
        questionnaire_upgrade_delete_untyped_questions();
        upgrade_mod_savepoint(true, 2026113102.02, 'questionnaire');
    }

    if ($oldversion < 2026113103.01) {
        // Add back the question index dropped when the 'deleted' field was changed to a timestamp.
        $table = new xmldb_table('questionnaire_question');
        $index = new xmldb_index('quest_question_sididx', XMLDB_INDEX_NOTUNIQUE, ['surveyid', 'deleted']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_mod_savepoint(true, 2026113103.01, 'questionnaire');
    }

    return true;
}
