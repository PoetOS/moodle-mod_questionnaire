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
 * Steps definitions related with the questionnaire activity.
 *
 * @package    mod_questionnaire
 * @category   test
 * @copyright  2016 Mike Churchward - Poet Open Source
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Behat\Context\Step\Given,
    Behat\Behat\Context\Step\When,
    Behat\Gherkin\Node\TableNode,
    Behat\Gherkin\Node\PyStringNode,
    Behat\Mink\Exception\ExpectationException;

/**
 * Questionnaire-related steps definitions.
 *
 * @package    mod_questionnaire
 * @category   test
 * @copyright  2016 Mike Churchward - Poet Open Source
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_questionnaire extends behat_base {
    /** @var array Maps old question IDs to new IDs when importing test data. */
    public $questionmap = [];
    /** @var array Maps old choice IDs to new IDs when importing test data. */
    public $choicemap = [];
    /** @var array Maps old response IDs to new IDs when importing test data. */
    public $responsemap = [];

    /**
     * Convert page names to URLs for steps like 'When I am on the "[page name]" page'.
     *
     * Recognised page names are:
     * | None so far!      |                                                              |
     *
     * @param string $page name of the page, with the component name removed e.g. 'Admin notification'.
     * @return moodle_url the corresponding URL.
     * @throws Exception with a meaningful error message if the specified page cannot be found.
     */
    protected function resolve_page_url(string $page): moodle_url {
        switch (strtolower($page)) {
            default:
                throw new Exception('Unrecognised quiz page type "' . $page . '."');
        }
    }

    /**
     * Convert page names to URLs for steps like 'When I am on the "[identifier]" "[page type]" page'.
     *
     * Recognised page names are:
     * | pagetype          | name meaning                                | description                                           |
     * | view              | Questionnaire name                          | The questionnaire info page (view.php)                |
     * | preview           | Questionnaire name                          | The questionnaire preview page (preview.php)          |
     * | questions         | Questionnaire name                          | The questionnaire questions page (questions.php)      |
     * | advsettings       | Questionnaire name                          | The advanced settings page (questions.php)            |
     * | nonrespondents    | Questionnaire name                          | The non-respondents page (show_nonrespondents.php)    |
     *
     * @param string $type identifies which type of page this is, e.g. 'preview'.
     * @param string $identifier identifies the particular page, e.g. 'Test questionnaire > preview > Attempt 1'.
     * @return moodle_url the corresponding URL.
     * @throws Exception with a meaningful error message if the specified page cannot be found.
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        switch (strtolower($type)) {
            case 'view':
                return new moodle_url(
                    '/mod/questionnaire/view.php',
                    ['id' => $this->get_cm_by_questionnaire_name($identifier)->id]
                );

            case 'preview':
                return new moodle_url(
                    '/mod/questionnaire/preview.php',
                    ['id' => $this->get_cm_by_questionnaire_name($identifier)->id]
                );

            case 'questions':
                return new moodle_url(
                    '/mod/questionnaire/questions.php',
                    ['id' => $this->get_cm_by_questionnaire_name($identifier)->id]
                );

            case 'advsettings':
                return new moodle_url(
                    '/mod/questionnaire/qsettings.php',
                    ['id' => $this->get_cm_by_questionnaire_name($identifier)->id]
                );

            case 'nonrespondents':
                return new moodle_url(
                    '/mod/questionnaire/show_nonrespondents.php',
                    ['id' => $this->get_cm_by_questionnaire_name($identifier)->id]
                );

            default:
                throw new Exception('Unrecognised questionnaire page type "' . $type . '."');
        }
    }

    /**
     * Adds a question to the questionnaire with the provided data.
     *
     * @Given /^I add a "([^"]*)" question and I fill the form with:$/
     *
     * @param string $questiontype The question type by text name to enter.
     * @param TableNode $fielddata
     */
    public function i_add_a_question_and_i_fill_the_form_with($questiontype, TableNode $fielddata) {
        $validtypes = [
            'Page break',
            'Check Boxes',
            'Date',
            'Dropdown Box',
            'Essay Box',
            'Label',
            'Numeric',
            'Radio Buttons',
            'Rate (scale 1..5)',
            'Text Box',
            'Yes/No',
            'Slider',
            'File',
        ];

        if (!in_array($questiontype, $validtypes)) {
            throw new ExpectationException('Invalid question type specified.', $this->getSession());
        }

        // We get option choices as CSV strings. If we have this, modify it for use in
        // multiline data.
        $rows = $fielddata->getRows();
        $hashrows = $fielddata->getRowsHash();
        if (isset($hashrows['Possible answers'])) {
            // Find the row that contained multiline data and add line breaks. Rows are two item arrays where the
            // first is an identifier and the second is the value.
            foreach ($rows as $key => $row) {
                if ($row[0] == 'Possible answers') {
                    $row[1] = str_replace(',', "\n", $row[1]);
                    $rows[$key] = $row;
                    break;
                }
            }
            $fielddata = new TableNode($rows);
        }
        if (isset($hashrows['Named degrees'])) {
            // Find the row that contained multiline data and add line breaks. Rows are two item arrays where the
            // first is an identifier and the second is the value.
            foreach ($rows as $key => $row) {
                if ($row[0] == 'Named degrees') {
                    $row[1] = str_replace(',', "\n", $row[1]);
                    $rows[$key] = $row;
                    break;
                }
            }
            $fielddata = new TableNode($rows);
        }

        $this->execute('behat_forms::i_set_the_field_to', ['id_typeid', $questiontype]);
        $this->execute('behat_forms::press_button', 'Add selected question type');
        if (isset($hashrows['id_dependquestions_and_1'])) {
            $this->execute('behat_forms::press_button', 'id_adddependencies_and');
        }
        if (isset($hashrows['id_dependquestions_or_1'])) {
            $this->execute('behat_forms::press_button', 'id_adddependencies_or');
        }
        $this->execute('behat_forms::i_set_the_following_fields_to_these_values', $fielddata);
        $this->execute('behat_forms::press_button', 'Save changes');
    }

    /**
     * Selects a radio button option in the named radio button group.
     *
     * @Given /^I click the "([^"]*)" radio button$/
     *
     * @param int $radioid
     */
    public function i_click_the_radio_button($radioid) {
        $session = $this->getSession();
        $page = $session->getPage();
        $radios = $page->findAll('xpath', '//input[@type="radio" and @id="' . $radioid . '"]');
        $radios[0]->click();
    }

    /**
     * Drags an element with the mouse held down long enough for a real drag, then drops it on another.
     *
     * Core's "I drag ... and I drop it in ..." step is quicker than core/sortable_list's 500 ms delay
     * before it creates the drag proxy, so it never tests a drop while the proxy is in the list.
     *
     * @When /^I hold and drag "([^"]*)" "([^"]*)" and I drop it on "([^"]*)" "([^"]*)"$/
     *
     * @param string $source The element to drag.
     * @param string $sourcetype The selector type of the element to drag.
     * @param string $target The element to drop it on.
     * @param string $targettype The selector type of the element to drop it on.
     */
    public function i_hold_and_drag_and_i_drop_it_on(string $source, string $sourcetype, string $target, string $targettype): void {
        if (!$this->running_javascript()) {
            throw new \Behat\Mink\Exception\DriverException('Drag and drop steps require javascript');
        }

        $webdriver = $this->getSession()->getDriver()->getWebDriver();
        $sourcenode = $webdriver->findElement(
            \Facebook\WebDriver\WebDriverBy::xpath($this->find($sourcetype, $source)->getXpath())
        );
        $targetnode = $webdriver->findElement(
            \Facebook\WebDriver\WebDriverBy::xpath($this->find($targettype, $target)->getXpath())
        );

        $webdriver->action()->clickAndHold($sourcenode)->perform();
        // Hold past core/sortable_list's 500 ms delay so it creates the drag proxy, as a real drag does.
        usleep(1000000);
        $webdriver->action()->moveToElement($targetnode)->perform();
        $webdriver->action()->release()->perform();
        $this->wait_for_pending_js();
    }

    /**
     * Adds a questions and responses to the questionnaire with the provided name.
     *
     * @Given /^"([^"]*)" has questions and responses$/
     *
     * @param string $questionnairename The name of an existing questionnaire.
     */
    public function has_questions_and_responses($questionnairename) {
        global $DB;

        if (!$questionnaire = $DB->get_record('questionnaire', ['name' => $questionnairename], 'id,sid')) {
            throw new ExpectationException('Invalid questionnaire name specified.', $this->getSession());
        }

        if (!$DB->record_exists('questionnaire_survey', ['id' => $questionnaire->sid])) {
            throw new ExpectationException('Questionnaire survey does not exist.', $this->getSession());
        }

        $this->add_question_data($questionnaire->sid);
        $this->add_response_data($questionnaire->id, $questionnaire->sid);
    }

    /**
     * Custom deleteddate for run cron task.
     *
     * @Given /^I custom deleted date in table questionnaire question for cron task$/
     */
    public function i_custom_deleted_date_in_table_questionnaire_question_for_cron_task() {
        global $DB;
        if (!$questionnaire = $DB->get_records_select("questionnaire_question", 'deleted IS NOT NULL')) {
            throw new ExpectationException('Invalid questionnaire name specified.', $this->getSession());
        }
        foreach ($questionnaire as $question) {
            $question->deleted = $question->deleted - 8 * 24 * 60 * 60;
            $DB->set_field('questionnaire_question', 'deleted', $question->deleted, ['id' => $question->id]);
        }
    }

    /**
     * Adds a question data to the given survey id.
     *
     * @param int $sid The id field of an existing questionnaire_survey record.
     * @return null
     */
    private function add_question_data($sid) {
        $questiondata = [
            [
                "id",
                "surveyid",
                "name",
                "typeid",
                "result_id",
                "length",
                "precise",
                "position",
                "content",
                "required",
                "deleted",
                "dependquestion",
                "dependchoice",
            ],
            ["1", $sid, "own car", "1", null, "0", "0", "1", "<p>Do you own a car?</p>", "y", null, "0", "0"],
            [
                "2",
                $sid,
                "optional",
                "2",
                null,
                "20",
                "25",
                "3",
                "<p>What is the colour of your car?</p>",
                "y",
                null,
                "121",
                "0",
            ],
            ["3", $sid, null, "99", null, "0", "0", "2", "break", "n", null, "0", "0"],
            [
                "4",
                $sid,
                "optional2",
                "1",
                null,
                "0",
                "0",
                "5",
                "<p>Do you sometimes use public transport to go to work?</p>",
                "y",
                null,
                "0",
                "0",
            ],
            ["5", $sid, null, "99", null, "0", "0", "4", "break", "n", null, "0", "0"],
            [
                "6",
                $sid,
                "entertext",
                "2",
                null,
                "20",
                "10",
                "6",
                "<p>Enter no more than 10 characters.<br></p>",
                "n",
                null,
                "0",
                "0",
            ],
            ["7", $sid, "q7", "5", null, "0", "0", "7", "<p>Check all that apply<br></p>", "n", null, "0", "0"],
            ["8", $sid, "q8", "9", null, "0", "0", "8", "<p>Enter today's date<br></p>", "n", null, "0", "0"],
            ["9", $sid, "q9", "6", null, "0", "0", "9", "<p>Choose One<br></p>", "n", null, "0", "0"],
            ["10", $sid, "q10", "3", null, "5", "0", "10", "<p>Write an essay<br></p>", "n", null, "0", "0"],
            ["11", $sid, "q11", "10", null, "10", "0", "11", "<p>Enter a number<br></p>", "n", null, "0", "0"],
            ["12", $sid, "q12", "4", null, "1", "0", "13", "<p>Choose a colour<br></p>", "n", null, "0", "0"],
            ["13", $sid, "q13", "8", null, "5", "1", "14", "<p>Rate this.<br></p>", "n", null, "0", "0"],
            ["14", $sid, null, "99", null, "0", "0", "12", "break", "n", time(), "0", "0"],
            ["15", $sid, null, "99", null, "0", "0", "12", "break", "n", null, "0", "0"],
            ["16", $sid, "Q1", "10", null, "3", "2", "15", "Enter a number<br><p><br></p>", "y", null, "0", "0"],
        ];

        $choicedata = [
            ["id", "questionid", "content", "value"],
            ["1", "7", "1", null],
            ["2", "7", "2", null],
            ["3", "7", "3", null],
            ["4", "7", "4", null],
            ["5", "7", "5", null],
            ["6", "9", "1", null],
            ["7", "9", "One", null],
            ["8", "9", "2", null],
            ["9", "9", "Two", null],
            ["10", "9", "3", null],
            ["11", "9", "Three", null],
            ["12", "12", "Red", null],
            ["13", "12", "Toyota", null],
            ["14", "12", "Bird", null],
            ["15", "12", "Blew", null],
            ["16", "13", "Good", null],
            ["17", "13", "Great", null],
            ["18", "13", "So-so", null],
            ["19", "13", "Lamp", null],
            ["20", "13", "Huh?", null],
            ["21", "7", "!other=Another number", null],
            ["22", "12", "!other=Something else", null],
        ];

        $this->add_data($questiondata, 'questionnaire_question', 'questionmap');
        $this->add_data($choicedata, 'questionnaire_quest_choice', 'choicemap', ['questionmap' => 'questionid']);
    }

    /**
     * Adds response data to the given questionnaire and survey id.
     *
     * @param int $qid The id field of an existing questionnaire record.
     * @param int $sid The id field of an existing questionnaire_survey record.
     * @return null
     */
    private function add_response_data($qid, $sid) {
        global $DB;

        $responses = [
            ["id", "questionnaireid", "submitted", "complete", "grade", "userid"],
            ["1", $qid, "1419011935", "y", "0", "2"],
            ["2", $qid, "1449064371", "y", "0", "2"],
            ["3", $qid, "1449258520", "y", "0", "2"],
            ["4", $qid, "1452020444", "y", "0", "2"],
            ["5", $qid, "1452804783", "y", "0", "2"],
            ["6", $qid, "1452806547", "y", "0", "2"],
            ["7", $qid, "1465415731", "n", "0", "2"],
        ];
        $this->add_data($responses, 'questionnaire_response', 'responsemap');

        $responsebool = [
            ["id", "responseid", "questionid", "choiceid"],
            ["", "1", "1", "y"],
            ["", "1", "4", "n"],
            ["", "2", "1", "y"],
            ["", "2", "4", "n"],
            ["", "3", "1", "n"],
            ["", "3", "4", "y"],
            ["", "4", "1", "y"],
            ["", "4", "4", "n"],
            ["", "5", "1", "n"],
            ["", "5", "4", "n"],
            ["", "6", "1", "n"],
            ["", "6", "4", "n"],
            ["", "7", "1", "y"],
            ["", "7", "4", "y"],
        ];
        $this->add_data(
            $responsebool,
            'questionnaire_response_bool',
            '',
            ['responsemap' => 'responseid', 'questionmap' => 'questionid']
        );

        $responsedate = [
            ["id", "responseid", "questionid", "response"],
            ["", "1", "8", "2014-12-19"],
            ["", "2", "8", "2015-12-02"],
            ["", "3", "8", "2015-12-04"],
            ["", "4", "8", "2016-01-06"],
            ["", "5", "8", "2016-01-13"],
            ["", "6", "8", "2016-01-13"],
        ];
        $this->add_data(
            $responsedate,
            'questionnaire_response_date',
            '',
            ['responsemap' => 'responseid', 'questionmap' => 'questionid']
        );

        $responseother = [
            ["id", "responseid", "questionid", "choiceid", "response"],
            ["", "5", "7", "21", "Forty-four"],
            ["", "6", "12", "22", "Green"],
            ["", "7", "7", "21", "5"],
        ];
        $this->add_data(
            $responseother,
            'questionnaire_response_other',
            '',
            ['responsemap' => 'responseid', 'questionmap' => 'questionid', 'choicemap' => 'choiceid']
        );

        $responserank = [
            ["id", "responseid", "questionid", "choiceid", "rankvalue"],
            ["", "1", "13", "16", "0"],
            ["", "1", "13", "17", "1"],
            ["", "1", "13", "18", "2"],
            ["", "1", "13", "19", "3"],
            ["", "1", "13", "20", "4"],
            ["", "2", "13", "16", "0"],
            ["", "2", "13", "17", "1"],
            ["", "2", "13", "18", "2"],
            ["", "2", "13", "19", "3"],
            ["", "2", "13", "20", "4"],
            ["", "3", "13", "16", "4"],
            ["", "3", "13", "17", "0"],
            ["", "3", "13", "18", "3"],
            ["", "3", "13", "19", "1"],
            ["", "3", "13", "20", "2"],
            ["", "4", "13", "16", "2"],
            ["", "4", "13", "17", "2"],
            ["", "4", "13", "18", "2"],
            ["", "4", "13", "19", "2"],
            ["", "4", "13", "20", "2"],
            ["", "5", "13", "16", "1"],
            ["", "5", "13", "17", "1"],
            ["", "5", "13", "18", "1"],
            ["", "5", "13", "19", "1"],
            ["", "5", "13", "20", "-1"],
            ["", "6", "13", "16", "2"],
            ["", "6", "13", "17", "3"],
            ["", "6", "13", "18", "-1"],
            ["", "6", "13", "19", "1"],
            ["", "6", "13", "20", "-1"],
            ["", "7", "13", "16", "-999"],
            ["", "7", "13", "17", "-999"],
            ["", "7", "13", "18", "-999"],
            ["", "7", "13", "19", "-999"],
            ["", "7", "13", "20", "-999"],
        ];
        $this->add_data(
            $responserank,
            'questionnaire_response_rank',
            '',
            ['responsemap' => 'responseid', 'questionmap' => 'questionid', 'choicemap' => 'choiceid']
        );

        $respmultiple = [
            ["id", "responseid", "questionid", "choiceid"],
            ["", "1", "7", "1"],
            ["", "1", "7", "3"],
            ["", "1", "7", "5"],
            ["", "2", "7", "4"],
            ["", "3", "7", "2"],
            ["", "3", "7", "4"],
            ["", "4", "7", "2"],
            ["", "4", "7", "4"],
            ["", "4", "7", "5"],
            ["", "5", "7", "2"],
            ["", "5", "7", "3"],
            ["", "5", "7", "21"],
            ["", "6", "7", "2"],
            ["", "6", "7", "5"],
            ["", "7", "7", "21"],
        ];
        $this->add_data(
            $respmultiple,
            'questionnaire_resp_multiple',
            '',
            ['responsemap' => 'responseid', 'questionmap' => 'questionid', 'choicemap' => 'choiceid']
        );

        $respsingle = [
            ["id", "responseid", "questionid", "choiceid"],
            ["", "1", "9", "7"],
            ["", "1", "12", "15"],
            ["", "2", "9", "7"],
            ["", "2", "12", "14"],
            ["", "3", "9", "11"],
            ["", "3", "12", "15"],
            ["", "4", "9", "6"],
            ["", "4", "12", "12"],
            ["", "5", "9", "6"],
            ["", "5", "12", "13"],
            ["", "6", "9", "7"],
            ["", "6", "12", "22"],
        ];
        $this->add_data(
            $respsingle,
            'questionnaire_resp_single',
            '',
            ['responsemap' => 'responseid', 'questionmap' => 'questionid', 'choicemap' => 'choiceid']
        );
    }

    /**
     * Helper function to insert record data, save mapping data and remap data where necessary.
     *
     * @param array $data Array of data record row arrays. The first row contains the field names.
     * @param string $datatable The name of the data table to insert records into.
     * @param string $mapvar The name of the object variable to store oldid / newid mappings (optional).
     * @param array|null $replvars Array of key/value pairs where key is the mapvar and value is the record field
     *                         to replace with mapped values.
     * @return null
     */
    private function add_data(array $data, $datatable, $mapvar = '', ?array $replvars = null) {
        global $DB;

        if ($replvars === null) {
            $replvars = [];
        }
        $fields = array_shift($data);
        foreach ($data as $row) {
            $record = new stdClass();
            foreach ($row as $key => $fieldvalue) {
                if ($fields[$key] == 'id') {
                    if (!empty($mapvar)) {
                        $oldid = $fieldvalue;
                    }
                } else if (($replvar = array_search($fields[$key], $replvars)) !== false) {
                    $record->{$fields[$key]} = $this->{$replvar}[$fieldvalue];
                } else {
                    $record->{$fields[$key]} = $fieldvalue;
                }
            }
            $newid = $DB->insert_record($datatable, $record);
            if (!empty($mapvar)) {
                $this->{$mapvar}[$oldid] = $newid;
            }
        }
    }
    /**
     * Open a report.php action URL directly, without a session key as a forged link would, and check it is refused.
     *
     * Behat fails any step that ends on an error page, so this step checks the refusal itself and then returns to
     * the questionnaire's view page.
     *
     * @Then /^opening the "(dvresp|dvallresp|dfs)" report action for questionnaire "([^"]*)" without a session key is refused$/
     * @param string $action
     * @param string $name questionnaire name.
     */
    public function opening_report_action_without_sesskey_is_refused(string $action, string $name): void {
        global $DB;
        $questionnaire = $this->get_questionnaire_by_name($name);
        $params = ['instance' => $questionnaire->id, 'action' => $action];
        if ($action === 'dvresp') {
            $rids = $DB->get_fieldset_select('questionnaire_response', 'id', 'questionnaireid = ?', [$questionnaire->id]);
            $params['rid'] = reset($rids);
        } else if ($action === 'dfs') {
            $params['downloadformat'] = 'csv';
        }
        $url = new moodle_url('/mod/questionnaire/report.php', $params);
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));

        $page = $this->getSession()->getPage();
        if (!$page->find('xpath', "//div[@data-rel='fatalerror']") || !str_contains($page->getText(), 'sesskey')) {
            throw new ExpectationException("The '{$action}' action was not refused for a missing session key", $this->getSession());
        }

        $cm = $this->get_cm_by_questionnaire_name($name);
        $this->getSession()->visit($this->locate_path('/mod/questionnaire/view.php?id=' . $cm->id));
    }

    /**
     * From one questionnaire's question page, try to permanently delete a question of another questionnaire using a
     * valid session key, as a forged link would, and check it is refused and the question's answers are untouched.
     *
     * Behat fails any step that ends on an error page, so this step checks the refusal itself and then returns to
     * the acting questionnaire's view page.
     *
     * @Then /^permanently deleting a question of questionnaire "([^"]*)" from questionnaire "([^"]*)" is refused$/
     * @param string $targetname name of the questionnaire that owns the question.
     * @param string $name name of the questionnaire whose question page is used.
     */
    public function permanently_deleting_other_question_is_refused(string $targetname, string $name): void {
        global $DB;
        $target = $this->get_questionnaire_by_name($targetname);
        $qids = $DB->get_fieldset_select(
            'questionnaire_question',
            'id',
            'surveyid = ? AND typeid <> ? ORDER BY id',
            [$target->sid, \mod_questionnaire\local\question_type::QUESPAGEBREAK]
        );
        $qid = reset($qids);
        $answers = $this->count_answers_for_question($qid);

        $cm = $this->get_cm_by_questionnaire_name($name);
        $this->getSession()->visit($this->locate_path('/mod/questionnaire/view.php?id=' . $cm->id));
        if (!preg_match('/"sesskey":"([^"]+)"/', $this->getSession()->getPage()->getContent(), $matches)) {
            throw new ExpectationException('No session key found on the page', $this->getSession());
        }
        $url = new moodle_url(
            '/mod/questionnaire/questions.php',
            ['id' => $cm->id, 'delpermanentlyq' => $qid, 'sesskey' => $matches[1]]
        );
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));

        $page = $this->getSession()->getPage();
        if (
            !$page->find('xpath', "//div[@data-rel='fatalerror']") ||
            !str_contains($page->getText(), get_string('invalidquestion', 'mod_questionnaire'))
        ) {
            throw new ExpectationException('Deleting another questionnaire\'s question was not refused', $this->getSession());
        }
        if (!$DB->record_exists('questionnaire_question', ['id' => $qid]) || $this->count_answers_for_question($qid) !== $answers) {
            throw new ExpectationException('Another questionnaire\'s question or its answers were changed', $this->getSession());
        }

        $this->getSession()->visit($this->locate_path('/mod/questionnaire/view.php?id=' . $cm->id));
    }

    /**
     * Count the answer rows stored for a question across all response tables.
     *
     * @param int $qid question id.
     * @return int
     */
    protected function count_answers_for_question(int $qid): int {
        global $DB;
        $tables = ['questionnaire_response_bool', 'questionnaire_response_date', 'questionnaire_resp_multiple',
            'questionnaire_response_other', 'questionnaire_response_rank', 'questionnaire_resp_single',
            'questionnaire_response_text', 'questionnaire_response_file'];
        return array_sum(array_map(fn($table) => $DB->count_records($table, ['questionid' => $qid]), $tables));
    }

    /**
     * Visit a questionnaire's popup preview or blank print page directly, as a typed or shared link would.
     *
     * @Given /^I visit the (popup preview|blank print) page of questionnaire "([^"]*)"$/
     * @param string $page
     * @param string $name questionnaire name.
     */
    public function i_visit_questionnaire_page_directly(string $page, string $name): void {
        $questionnaire = $this->get_questionnaire_by_name($name);
        if ($page === 'popup preview') {
            $cm = $this->get_cm_by_questionnaire_name($name);
            $url = new moodle_url('/mod/questionnaire/preview.php', ['id' => $cm->id, 'popup' => 1]);
        } else {
            $url = new moodle_url(
                '/mod/questionnaire/print.php',
                ['qid' => $questionnaire->id, 'rid' => 0, 'courseid' => $questionnaire->course, 'sec' => 1]
            );
        }
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));
    }

    /**
     * Open the "Add questionnaire" form's survey preview of a questionnaire for another course, and check it is refused.
     *
     * Behat fails any step that ends on an error page, so this step checks the refusal itself and then returns to
     * the course page.
     *
     * @Then /^previewing questionnaire "([^"]*)" for adding to course "([^"]*)" is refused$/
     * @param string $name questionnaire name.
     * @param string $coursename full name of the course the questionnaire would be added to.
     */
    public function previewing_for_adding_is_refused(string $name, string $coursename): void {
        global $DB;
        $questionnaire = $this->get_questionnaire_by_name($name);
        $courseid = $DB->get_field('course', 'id', ['fullname' => $coursename], MUST_EXIST);
        $url = new moodle_url(
            '/mod/questionnaire/preview.php',
            ['sid' => $questionnaire->sid, 'popup' => 1, 'qid' => $questionnaire->id, 'courseid' => $courseid]
        );
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));

        if (!$this->getSession()->getPage()->find('xpath', "//div[@data-rel='fatalerror']")) {
            throw new ExpectationException("Previewing '{$name}' for '{$coursename}' was not refused", $this->getSession());
        }
        $this->getSession()->visit($this->locate_path('/course/view.php?id=' . $courseid));
    }

    /**
     * Checks that RGraph has drawn on the page's feedback chart canvases, not just that they exist.
     *
     * @Then /^the questionnaire feedback chart should be drawn$/
     */
    public function the_questionnaire_feedback_chart_should_be_drawn(): void {
        $js = <<<'JS'
            (function() {
                var canvases = document.querySelectorAll('canvas[id^="questionnaire-chart-"]');
                if (!canvases.length) {
                    return false;
                }
                return Array.prototype.every.call(canvases, function(canvas) {
                    var blank = document.createElement('canvas');
                    blank.width = canvas.width;
                    blank.height = canvas.height;
                    return canvas.toDataURL() !== blank.toDataURL();
                });
            })()
        JS;
        if (!$this->evaluate_script($js)) {
            throw new ExpectationException('The feedback chart has not been drawn', $this->getSession());
        }
    }

    /**
     * Add an essay question with the given HTML text to a questionnaire, saved without a trust flag.
     *
     * @Given /^questionnaire "([^"]*)" has an essay question named "([^"]*)" with this text:$/
     * @param string $name questionnaire name.
     * @param string $questionname
     * @param PyStringNode $text
     */
    public function questionnaire_has_essay_question_with_text(string $name, string $questionname, PyStringNode $text): void {
        $record = $this->get_questionnaire_by_name($name);
        $generator = testing_util::get_data_generator()->get_plugin_generator('mod_questionnaire');
        $questiondata = ['surveyid' => $record->sid, 'name' => $questionname, 'typeid' => QUESESSAY, 'content' => $text->getRaw()];
        $generator->create_question(\mod_questionnaire\questionnaire::from_instanceid($record->id), $questiondata);
    }

    /**
     * Set a questionnaire's survey information to the given HTML, saved without a trust flag.
     *
     * @Given /^the survey information of questionnaire "([^"]*)" is:$/
     * @param string $name questionnaire name.
     * @param PyStringNode $text
     */
    public function the_survey_information_is(string $name, PyStringNode $text): void {
        global $DB;
        $DB->set_field('questionnaire_survey', 'info', $text->getRaw(), ['id' => $this->get_questionnaire_by_name($name)->sid]);
    }

    /**
     * Open the editing form of a questionnaire question.
     *
     * @When /^I open the edit page of question "([^"]*)" of questionnaire "([^"]*)"$/
     * @param string $questionname
     * @param string $name questionnaire name.
     */
    public function i_open_the_question_edit_page(string $questionname, string $name): void {
        global $DB;
        $record = $this->get_questionnaire_by_name($name);
        $qid = $DB->get_field('questionnaire_question', 'id', ['surveyid' => $record->sid, 'name' => $questionname], MUST_EXIST);
        $cm = $this->get_cm_by_questionnaire_name($name);
        $url = new moodle_url('/mod/questionnaire/questions.php', ['id' => $cm->id, 'action' => 'question', 'qid' => $qid]);
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));
    }

    /**
     * Make a questionnaire's survey public and have another questionnaire use it, as when it is added to another course.
     *
     * @Given /^questionnaire "([^"]*)" uses the public survey of questionnaire "([^"]*)"$/
     * @param string $name questionnaire that uses the survey.
     * @param string $mastername questionnaire that owns the survey.
     */
    public function questionnaire_uses_public_survey(string $name, string $mastername): void {
        global $DB;
        $master = $this->get_questionnaire_by_name($mastername);
        $DB->set_field('questionnaire_survey', 'realm', 'public', ['id' => $master->sid]);
        $DB->set_field('questionnaire', 'sid', $master->sid, ['id' => $this->get_questionnaire_by_name($name)->id]);
    }

    /**
     * Move all responses of one questionnaire to another, as if they had been made there.
     *
     * @Given /^the responses of questionnaire "([^"]*)" were made in questionnaire "([^"]*)"$/
     * @param string $fromname
     * @param string $toname
     */
    public function the_responses_were_made_in(string $fromname, string $toname): void {
        global $DB;
        $from = $this->get_questionnaire_by_name($fromname);
        $to = $this->get_questionnaire_by_name($toname);
        $DB->set_field('questionnaire_response', 'questionnaireid', $to->id, ['questionnaireid' => $from->id]);
    }

    /**
     * Open the current user's own response page compared with a group, as a typed link would, and check it is refused.
     *
     * Behat fails any step that ends on an error page, so this step checks the refusal itself and then returns to
     * the questionnaire's view page.
     *
     * @Then /^comparing my response to questionnaire "([^"]*)" with group "([^"]*)" is refused$/
     * @param string $name questionnaire name.
     * @param string $groupname
     */
    public function comparing_my_response_with_group_is_refused(string $name, string $groupname): void {
        global $DB;
        $questionnaire = $this->get_questionnaire_by_name($name);
        $groupid = $DB->get_field('groups', 'id', ['name' => $groupname, 'courseid' => $questionnaire->course], MUST_EXIST);
        $url = new moodle_url(
            '/mod/questionnaire/myreport.php',
            ['instance' => $questionnaire->id, 'action' => 'vresp', 'group' => $groupid]
        );
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));

        $page = $this->getSession()->getPage();
        if (
            !$page->find('xpath', "//div[@data-rel='fatalerror']") ||
            !str_contains($page->getText(), get_string('nopermissions', 'mod_questionnaire'))
        ) {
            throw new ExpectationException("Comparing with group '{$groupname}' was not refused", $this->getSession());
        }

        $cm = $this->get_cm_by_questionnaire_name($name);
        $this->getSession()->visit($this->locate_path('/mod/questionnaire/view.php?id=' . $cm->id));
    }

    /**
     * Give all responses of a questionnaire to a user, as if that user had made them.
     *
     * @Given /^the responses of questionnaire "([^"]*)" were made by "([^"]*)"$/
     * @param string $name questionnaire name.
     * @param string $username
     */
    public function the_responses_were_made_by(string $name, string $username): void {
        global $DB;
        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $questionnaireid = $this->get_questionnaire_by_name($name)->id;
        $DB->set_field('questionnaire_response', 'userid', $userid, ['questionnaireid' => $questionnaireid]);
    }

    /**
     * Get a questionnaire by name.
     *
     * @param string $name questionnaire name.
     * @return stdClass the corresponding DB row.
     */
    protected function get_questionnaire_by_name(string $name): stdClass {
        global $DB;
        return $DB->get_record('questionnaire', ['name' => $name], '*', MUST_EXIST);
    }

    /**
     * Get a questionnaire cmid from the quiz name.
     *
     * @param string $name questionnaire name.
     * @return stdClass cm from get_coursemodule_from_instance.
     */
    protected function get_cm_by_questionnaire_name(string $name): stdClass {
        $questionnaire = $this->get_questionnaire_by_name($name);
        return get_coursemodule_from_instance('questionnaire', $questionnaire->id, $questionnaire->course);
    }

    /**
     * Uploads a file to the specified filemanager leaving other fields in upload form default.
     *
     * The paths should be relative to moodle codebase.
     *
     * @When /^I upload "(?P<filepath_string>(?:[^"]|\\")*)" to questionnaire "(?P<question_string>(?:[^"]|\\")*)" filemanager$/
     * @param string $filepath
     * @param string $question
     */
    public function i_upload_file_to_questionnaire_question_filemanager($filepath, $question) {
        $this->upload_file_to_question_filemanager_questionnaire($filepath, $question, new TableNode([]), false);
    }

    /**
     * Try to get the filemanager node of a given question.
     *
     * @param string $question
     * @return \Behat\Mink\Element\NodeElement|null
     */
    protected function get_filepicker_node(string $question) {
        // More info about the problem (in case there is a problem).
        $exception = new ExpectationException('The filepicker for the question with text "' . $question .
            '" can not be found', $this->getSession());

        $filepickercontainer = $this->find(
            'xpath',
            "//p[contains(.,'" . $question . "')]" .
            "/ancestor::div[contains(concat(' ', normalize-space(@class), ' '), ' qn-question ')]" .
            "//following::div[contains(concat(' ', normalize-space(@class), ' '), ' qn-answer ')]" .
            "//descendant::*[@data-fieldtype = 'filemanager' or @data-fieldtype = 'filepicker']",
            $exception
        );

        return $filepickercontainer;
    }

    /**
     * Uploads a file to filemanager
     *
     * @param string $filepath Normally a path relative to $CFG->dirroot, but can be an absolute path too.
     * @param string $question A question text.
     * @param TableNode $data Data to fill in upload form
     * @param false|string $overwriteaction false if we don't expect that file with the same name already exists,
     *     or button text in overwrite dialogue ("Overwrite", "Rename to ...", "Cancel")
     * @throws DriverException
     * @throws ExpectationException Thrown by behat_base::find
     */
    protected function upload_file_to_question_filemanager_questionnaire(
        $filepath,
        $question,
        TableNode $data,
        $overwriteaction = false
    ) {
        global $CFG;

        if (!$this->has_tag('_file_upload')) {
            throw new DriverException('File upload tests must have the @_file_upload tag on either the scenario or feature.');
        }

        $filemanagernode = $this->get_filepicker_node($question);

        // Opening the select repository window and selecting the upload repository.
        $this->open_add_file_window($filemanagernode, get_string('pluginname', 'repository_upload'));

        // Ensure all the form is ready.
        $noformexception = new ExpectationException('The upload file form is not ready', $this->getSession());
        $this->find(
            'xpath',
            "//div[contains(concat(' ', normalize-space(@class), ' '), ' container ')]" .
            "[contains(concat(' ', normalize-space(@class), ' '), ' repository_upload ')]" .
            "/descendant::div[contains(concat(' ', normalize-space(@class), ' '), ' file-picker ')]" .
            "/descendant::div[contains(concat(' ', normalize-space(@class), ' '), ' fp-content ')]" .
            "/descendant::div[contains(concat(' ', normalize-space(@class), ' '), ' fp-upload-form ')]" .
            "/descendant::form",
            $noformexception
        );
        // After this we have the elements we want to interact with.

        // Form elements to interact with.
        $file = $this->find_file('repo_upload_file');

        // Attaching specified file to the node.
        // Make a path starting with 'admin/' absolute.
        if (substr($filepath, 0, 6) === 'admin/') {
            $filepath = $CFG->dirroot . DIRECTORY_SEPARATOR . 'admin' .
                DIRECTORY_SEPARATOR . substr($filepath, 6);
        }
        $filepath = str_replace('/', DIRECTORY_SEPARATOR, $filepath);
        if (!is_readable($filepath)) {
            $filepath = $CFG->dirroot . DIRECTORY_SEPARATOR . $filepath;
            if (!is_readable($filepath)) {
                throw new ExpectationException('The file to be uploaded does not exist.', $this->getSession());
            }
        }
        $file->attachFile($filepath);

        // Fill the form in Upload window.
        $datahash = $data->getRowsHash();

        // The action depends on the field type.
        foreach ($datahash as $locator => $value) {
            $field = behat_field_manager::get_form_field_from_label($locator, $this);

            // Delegates to the field class.
            $field->set_value($value);
        }

        // Submit the file.
        $submit = $this->find_button(get_string('upload', 'repository'));
        $submit->press();

        // We wait for all the JS to finish as it is performing an action.
        $this->getSession()->wait(self::get_timeout(), self::PAGE_READY_JS);

        if ($overwriteaction !== false) {
            $overwritebutton = $this->find_button($overwriteaction);
            $this->ensure_node_is_visible($overwritebutton);
            $overwritebutton->click();

            // We wait for all the JS to finish.
            $this->getSession()->wait(self::get_timeout(), self::PAGE_READY_JS);
        }
    }

    /**
     * Opens the filepicker modal window and selects the repository.
     *
     * @param NodeElement $filemanagernode The filemanager or filepicker form element DOM node.
     * @param mixed $repositoryname The repo name.
     * @return void
     * @throws ExpectationException Thrown by behat_base::find
     */
    protected function open_add_file_window($filemanagernode, $repositoryname) {
        $exception = new ExpectationException('No files can be added to the specified filemanager', $this->getSession());

        // We should deal with single-file and multiple-file filemanagers,
        // catching the exception thrown by behat_base::find() in case is not multiple.
        $this->execute('behat_general::i_click_on_in_the', [
            'div.fp-btn-add a, input.fp-btn-choose', 'css_element',
            $filemanagernode, 'NodeElement',
        ]);

        // Wait for the default repository (if any) to load. This checks that
        // the relevant div exists and that it does not include the loading image.
        $this->ensure_element_exists(
            "//div[contains(concat(' ', normalize-space(@class), ' '), ' file-picker ')]" .
            "//div[contains(concat(' ', normalize-space(@class), ' '), ' fp-content ')]" .
            "[not(descendant::div[contains(concat(' ', normalize-space(@class), ' '), ' fp-content-loading ')])]",
            'xpath_element'
        );

        // Getting the repository link and opening it.
        $repoexception =
            new ExpectationException('The "' . $repositoryname . '" repository has not been found', $this->getSession());

        // Avoid problems with both double and single quotes in the same string.
        $repositoryname = behat_context_helper::escape($repositoryname);

        // Here we don't need to look inside the selected element because there can only be one modal window.
        // Apparently there are some of these repo elements. So if the first one is not visible, check out
        // the next one.
        $repositorylinks = $this->find_all(
            'xpath',
            "//div[contains(concat(' ', normalize-space(@class), ' '), ' fp-repo-area ')]" .
            "//descendant::span[contains(concat(' ', normalize-space(@class), ' '), ' fp-repo-name ')]" .
            "[normalize-space(.)=$repositoryname]",
            $repoexception
        );

        foreach ($repositorylinks as $repositorylink) {
            try {
                $this->ensure_node_is_visible($repositorylink);
            } catch (Exception $exception) {
                $repositorylink = $exception;
            }
        }
        if ($repositorylink instanceof \Exception) {
            throw new $repositorylink();
        }
        // Selecting the repo.
        if (!$repositorylink->getParent()->getParent()->hasClass('active')) {
            // If the repository link is active, then the repository is already loaded.
            // Clicking it while it's active causes issues, so only click it when it isn't (see MDL-51014).
            $this->execute('behat_general::i_click_on', [$repositorylink, 'NodeElement']);
        }
    }
}
