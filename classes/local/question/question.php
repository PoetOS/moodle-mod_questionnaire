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
 * This file contains the parent class for questionnaire question types.
 *
 * @author Mike Churchward
 * @copyright 2016 onward Mike Churchward (mike.churchward@poetopensource.org)
 * @license http://www.gnu.org/copyleft/gpl.html GNU Public License
 * @package mod_questionnaire
 */

namespace mod_questionnaire\local\question;

use mod_questionnaire\edit_question_form;
use mod_questionnaire\local\db\question_record;
use mod_questionnaire\local\db\question_type_record;
use mod_questionnaire\local\question_type;
use mod_questionnaire\local\trusttext;
use mod_questionnaire\local\response\response;
use mod_questionnaire\questionnaire;
use html_writer;
use stdClass;

// Constants.
define('QUESCHOOSE', 0);
define('QUESYESNO', 1);
define('QUESTEXT', 2);
define('QUESESSAY', 3);
define('QUESRADIO', 4);
define('QUESCHECK', 5);
define('QUESDROP', 6);
define('QUESRATE', 8);
define('QUESDATE', 9);
define('QUESNUMERIC', 10);
define('QUESSLIDER', 11);
define('QUESFILE', 12);
define('QUESPAGEBREAK', 99);
define('QUESSECTIONTEXT', 100);

/**
 * Class for describing a question
 *
 * @author Mike Churchward
 * @copyright 2016 onward Mike Churchward (mike.churchward@poetopensource.org)
 * @package mod_questionnaire
 */
abstract class question {
    // Class Properties.

    /**
     * Backing persistent record for all DB columns (surveyid, name, typeid, length,
     * precise, position, content, required, deleted, extradata, resultid).
     * Null only briefly before the constructor initialises it; set to a new empty
     * record in __set so that subclass pre-constructor default assignments are buffered.
     *
     * @var question_record|null
     */
    protected ?question_record $record = null;

    /**
     * The question_type for this question (loaded from questionnaire_question_type table).
     * Provides $type (name string), $haschoices and $responsetable.
     *
     * @var question_type|null
     */
    protected ?question_type $questiontype = null;

    /**
     * Buffer for DB-column values assigned by subclass constructors (via set_length() etc.)
     * before parent::__construct() has had a chance to initialise $this->record.
     * Applied to the record for new questions only; ignored when loading from DB.
     *
     * @var array
     */
    private array $preinit = [];

    /** @var int Running count of the choice options rendered in this request, used to give each a unique HTML id. */
    private static int $choiceidcounter = 0;

    /** @var array $choices Array holding any choices for this question. */
    public $choices = [];

    /** @var array $dependencies Array holding any dependencies for this question. */
    public $dependencies = [];

    /** @var string $qlegend The question's legend. */
    public $qlegend = '';

    /** @var string $allchoices The list of all question's choices. */
    public $allchoices = '';

    /** @var bool $isprint The isprint flag. */
    public $isprint = false;

    /** @var \context|null $context The module context. */
    public $context = null;

    /** @var object|null $responsetype The response type handler for this question. */
    public $responsetype = null;

    /** @var int|null $qid The id assigned after inserting a new question record. */
    public $qid = null;

    /** @var mixed $resultid Legacy response result id (not loaded from DB; set transiently). */
    public $resultid = null;

    /** @var mixed $dependquestion Legacy dependency question id. */
    public $dependquestion = null;

    /** @var mixed $dependchoice Legacy dependency choice id. */
    public $dependchoice = null;

    /** @var int|null $sid The survey id, set by locallib when building question edit forms. */
    public $sid = null;

    /** @var array $dependquestionsand Dependency question+choice ids for "and" logic (locallib form builder). */
    public $dependquestionsand = [];

    /** @var array $dependlogicand Dependency logic values for "and" conditions (locallib form builder). */
    public $dependlogicand = [];

    /** @var array $dependquestionsor Dependency question+choice ids for "or" logic (locallib form builder). */
    public $dependquestionsor = [];

    /** @var array $dependlogicor Dependency logic values for "or" conditions (locallib form builder). */
    public $dependlogicor = [];

    /** @var array $notifications Array of extra messages for display purposes. */
    private $notifications = [];

    /** @var \questionnaire|null The parent questionnaire object, set during rendering. */
    protected $questionnaire = null;

    // Class Methods.

    /**
     * The class constructor
     * @param int $id
     * @param \stdClass $question
     * @param \context $context
     * @param array $params
     */
    public function __construct($id = 0, $question = null, $context = null, $params = []) {
        // Determine which DB-backed properties were pre-set by a subclass constructor
        // before this parent constructor was called (e.g. text sets length=20, rate sets
        // length=5).  Those are held in $this->preinit (see __set) and applied below only
        // when constructing a brand-new question with no stored data.
        if ($id) {
            // Load existing question from the database.
            $loaded = question_record::get_record(['id' => $id]);
            $this->record = $loaded ?: new question_record();
        } else if (is_object($question)) {
            // Construct from a supplied stdClass (e.g. passed in from a list query).
            $this->record = new question_record(0, $question);
        } else {
            // Brand-new question; start with an empty record and apply any subclass
            // defaults that were buffered in $this->preinit before this constructor ran.
            $this->record = new question_record();
            foreach ($this->preinit as $field => $default) {
                $this->record->set($field, $default);
            }
        }
        $this->preinit = [];

        // Apply caller-supplied overrides ($params keys map to DB columns or declared props).
        $dbfields = ['surveyid', 'name', 'typeid', 'length', 'precise',
                     'position', 'content', 'contenttrust', 'required', 'deleted', 'extradata'];
        foreach ($params as $property => $value) {
            if ($property === 'id') {
                $stub = new \stdClass();
                $stub->id = (int)$value;
                $this->record->from_record($stub);
            } else if (in_array($property, $dbfields, true)) {
                $this->record->set($property, $value);
            } else if (property_exists($this, $property)) {
                $this->$property = $value;
            }
        }

        // Resolve the question_type (cached per typeid for the request lifetime).
        $typeid = $this->record->get('typeid');
        if ($typeid) {
            $this->questiontype = question_type::from_typeid($typeid);
        }

        // Load choices and dependencies when there is a persisted record to query.
        if ($id || is_object($question)) {
            if (!empty($question->choices)) {
                $this->choices = $question->choices;
            } else if ($this->questiontype && $this->questiontype->haschoices === 'y') {
                $this->get_choices();
            }
            $this->get_dependencies();
        }

        $this->context = $context;

        if ($respclass = $this->responseclass()) {
            $this->responsetype = new $respclass($this);
        }
    }

    // Named accessors for DB-backed fields.

    /**
     * Get the question id.
     * @return int
     */
    public function id(): int {
        return $this->record ? (int)$this->record->get('id') : 0;
    }

    /**
     * Get the survey id this question belongs to.
     * @return int
     */
    public function surveyid(): int {
        return $this->record ? (int)$this->record->get('surveyid') : 0;
    }

    /**
     * Get the question name.
     * @return string
     */
    public function name(): string {
        return $this->record ? (string)$this->record->get('name') : '';
    }

    /**
     * Get the question type id.
     * @return int
     */
    public function typeid(): int {
        return $this->record ? (int)$this->record->get('typeid') : 0;
    }

    /**
     * Get the question type name string (e.g. 'radio', 'check'), or empty string if not set.
     * @return string
     */
    public function type(): string {
        return $this->questiontype ? $this->questiontype->type : '';
    }

    /**
     * Get the response table name for this question type, or null if not applicable.
     * @return string|null
     */
    public function responsetable(): ?string {
        return $this->questiontype ? $this->questiontype->responsetable : null;
    }

    /**
     * Get the question length value.
     * @return int
     */
    public function length(): int {
        return $this->record ? (int)$this->record->get('length') : 0;
    }

    /**
     * Get the question precise value.
     * @return int
     */
    public function precise(): int {
        return $this->record ? (int)$this->record->get('precise') : 0;
    }

    /**
     * Get the question position.
     * @return int
     */
    public function position(): int {
        return $this->record ? (int)$this->record->get('position') : 0;
    }

    /**
     * Get the question content string.
     * @return string|null
     */
    public function content(): ?string {
        return $this->record ? (string) $this->record->get('content') : null;
    }

    /**
     * Get the trust flag for the question text and its choices (see \mod_questionnaire\local\trusttext).
     *
     * @return int
     */
    public function content_trust(): int {
        return $this->record ? (int)$this->record->get('contenttrust') : 0;
    }

    /**
     * Format HTML written by the question's author (question text, choices, degree labels) for display, without
     * cleaning, as authoring questions is a capability that carries RISK_XSS.
     *
     * @param string|null $text
     * @param array $options Other format_text() options.
     * @return string
     */
    public function format_content(?string $text, array $options = []): string {
        return format_text((string)$text, FORMAT_HTML, ['noclean' => true] + $options);
    }

    /**
     * Get the deleted flag.
     * @return string
     */
    public function deleted(): string {
        return $this->record ? (string)$this->record->get('deleted') : 'n';
    }

    /**
     * Get the extradata field.
     * @return string|null
     */
    public function extradata(): ?string {
        return $this->record ? $this->record->get('extradata') : null;
    }

    // Named setters for DB-backed fields.

    /**
     * Set the question id.
     * @param int $value
     */
    public function set_id(int $value): void {
        $stub = new \stdClass();
        $stub->id = $value;
        if ($this->record) {
            $this->record->from_record($stub);
        } else {
            $this->preinit['id'] = $value;
        }
    }

    /**
     * Set the survey id.
     * @param int $value
     */
    public function set_surveyid(int $value): void {
        if ($this->record) {
            $this->record->set('surveyid', $value);
        } else {
            $this->preinit['surveyid'] = $value;
        }
    }

    /**
     * Set the question name.
     * @param string $value
     */
    public function set_name(string $value): void {
        if ($this->record) {
            $this->record->set('name', $value);
        } else {
            $this->preinit['name'] = $value;
        }
    }

    /**
     * Set the question type id.
     * @param int $value
     */
    public function set_typeid(int $value): void {
        if ($this->record) {
            $this->record->set('typeid', $value);
        } else {
            $this->preinit['typeid'] = $value;
        }
    }

    /**
     * Set the question position.
     * @param int $value
     */
    public function set_position(int $value): void {
        if ($this->record) {
            $this->record->set('position', $value);
        } else {
            $this->preinit['position'] = $value;
        }
    }

    /**
     * Set the question content string.
     * @param string $value
     */
    public function set_content(string $value): void {
        if ($this->record) {
            $this->record->set('content', $value);
        } else {
            $this->preinit['content'] = $value;
        }
    }

    /**
     * Set the question length value.
     * @param int $value
     */
    public function set_length(int $value): void {
        if ($this->record) {
            $this->record->set('length', $value);
        } else {
            $this->preinit['length'] = $value;
        }
    }

    /**
     * Set the question precise value.
     * @param int $value
     */
    public function set_precise(int $value): void {
        if ($this->record) {
            $this->record->set('precise', $value);
        } else {
            $this->preinit['precise'] = $value;
        }
    }

    /**
     * Set the deleted flag.
     * @param string|null $value
     */
    public function set_deleted(?string $value): void {
        if ($this->record) {
            $this->record->set('deleted', $value);
        } else {
            $this->preinit['deleted'] = $value;
        }
    }

    /**
     * Set the extradata field.
     * @param string|null $value
     */
    public function set_extradata(?string $value): void {
        if ($this->record) {
            $this->record->set('extradata', $value);
        } else {
            $this->preinit['extradata'] = $value;
        }
    }

    /**
     * Set the required field value in memory only (no DB write).
     * Accepts bool or raw 'y'/'n' string.
     * @param mixed $value
     */
    public function set_required_value(mixed $value): void {
        $rval = is_bool($value) ? ($value ? 'y' : 'n') : (string)$value;
        if ($this->record) {
            $this->record->set('required', $rval);
        } else {
            $this->preinit['required'] = $rval;
        }
    }

    /**
     * Return a plain stdClass containing all form-relevant question properties.
     *
     * PHP's (array) cast excludes magic __get properties, so moodleform::set_data()
     * cannot populate hidden fields (id, typeid, etc.) from a question object directly.
     * This method materialises both the DB-backed magic fields and the declared public
     * fields into a single flat stdClass that set_data() can work with.
     *
     * @return \stdClass
     */
    public function form_data(): \stdClass {
        $data = new \stdClass();
        // DB-backed fields — use named accessors.
        $data->id = $this->id();
        $data->surveyid = $this->surveyid();
        $data->name = $this->name();
        $data->typeid = $this->typeid();
        $data->length = $this->length();
        $data->precise = $this->precise();
        $data->position = $this->position();
        $data->content = $this->content();
        $data->required = $this->record ? $this->record->get('required') : null;
        $data->deleted = $this->deleted();
        $data->extradata = $this->extradata();
        // Declared public properties used by the edit-question form.
        $data->qid = $this->qid;
        $data->sid = $this->sid;
        $data->choices = $this->choices;
        $data->allchoices = $this->allchoices;
        $data->dependquestion = $this->dependquestion;
        $data->dependchoice = $this->dependchoice;
        $data->dependquestionsand = $this->dependquestionsand;
        $data->dependlogicand = $this->dependlogicand;
        $data->dependquestionsor = $this->dependquestionsor;
        $data->dependlogicor = $this->dependlogicor;
        return $data;
    }

    /**
     * Short name for this question type - no spaces, etc..
     * @return string
     */
    abstract public function helpname();

    /**
     * Build a question from data.
     * @param int $qtype
     * @param int|array $qdata
     * @param \stdClass $context
     * @return mixed
     */
    public static function question_builder($qtype, $qdata = null, $context = null) {
        $qclassname = '\\mod_questionnaire\\local\\question\\' . self::qtypename($qtype);
        $qid = 0;
        if (!empty($qdata) && is_array($qdata)) {
            $qdata = (object)$qdata;
        } else if (!empty($qdata) && is_int($qdata)) {
            $qid = $qdata;
        }
        return new $qclassname($qid, $qdata, $context, ['typeid' => $qtype]);
    }

    /**
     * Return the different question type names.
     * @param int $qtype
     * @return string
     */
    public static function qtypename($qtype) {
        return question_type::qtypename((int)$qtype);
    }

    /**
     * Return all of the different question type names.
     * @return array
     */
    public static function qtypenames() {
        return question_type::qtypenames();
    }

    /**
     * Override and return true if the question has choices.
     * @return bool
     */
    public function has_choices() {
        return false;
    }

    /**
     * Return all question type IDs whose questions have choice records.
     *
     * Queries the questionnaire_question_type table and caches the result for the
     * duration of the request.
     *
     * @return int[]
     */
    public static function typeids_with_choices(): array {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $records = question_type_record::get_records(['haschoices' => 'y']);
        $cache = [];
        foreach ($records as $record) {
            $cache[] = (int)$record->get('typeid');
        }
        return $cache;
    }

    /**
     * Load any choices into the object.
     * @throws \dml_exception
     */
    private function get_choices() {
        $choicerecs = \mod_questionnaire\local\db\choice_record::get_for_question($this->id());
        if ($choicerecs) {
            foreach ($choicerecs as $choicerec) {
                $this->choices[$choicerec->get('id')] =
                    \mod_questionnaire\local\question\choice::create_from_data($choicerec->to_record());
            }
        } else {
            $this->choices = [];
        }
    }

    /**
     * Return true if this question has been marked as required.
     * @return bool
     */
    public function required() {
        return $this->record ? $this->record->get('required') == 'y' : false;
    }

    /**
     * Return true if the question has defined dependencies.
     * @return bool
     */
    public function has_dependencies() {
        return !empty($this->dependencies);
    }

    /**
     * Override this and return true if the question type allows dependent questions.
     * @return bool
     */
    public function allows_dependents() {
        return false;
    }

    /**
     * Load any dependencies.
     */
    private function get_dependencies() {
        $this->dependencies = [];
        $deprecs = \mod_questionnaire\local\db\dependency_record::get_records(
            ['questionid' => $this->id(), 'surveyid' => $this->surveyid()]
        );
        foreach ($deprecs as $deprec) {
            $did = $deprec->get('id');
            $this->dependencies[$did] = new \stdClass();
            $this->dependencies[$did]->dependquestionid = $deprec->get('dependquestionid');
            $this->dependencies[$did]->dependchoiceid = $deprec->get('dependchoiceid');
            $this->dependencies[$did]->dependlogic = $deprec->get('dependlogic');
            $this->dependencies[$did]->dependandor = $deprec->get('dependandor');
        }
    }

    /**
     * Parse a choice content string and return its components.
     *
     * Examines the content of a possible answer from radio button, check box, or rate question
     * and returns an object with the following properties:
     * - text:    displayable text component
     * - image:   img tag markup if an image was embedded, or empty string; it is raw author markup,
     *            so show it only through format_content() together with the text
     * - modname: named-modality prefix (before '::'), or empty string
     * - title:   image title/alt text, or empty string
     *
     * @param string $content
     * @return stdClass
     */
    public static function parse_choice_content(string $content): stdClass {
        $contents = new stdClass();
        $contents->text = '';
        $contents->image = '';
        $contents->modname = '';
        $contents->title = '';
        // Has image.
        if (preg_match('/(<img)\s .*(src="(.[^"]{1,})")/isxmU', $content, $matches)) {
            $contents->image = $matches[0];
            $imageurl = $matches[3];
            // Image has a title or alt text: use one of them.
            if (
                preg_match('/(title=.)([^"]{1,})/', $content, $matches) ||
                preg_match('/(alt=.)([^"]{1,})/', $content, $matches)
            ) {
                $contents->title = $matches[2];
            } else {
                // Image has no title nor alt text: use its filename (without the extension).
                preg_match("/.*\/(.*)\..*$/", $imageurl, $matches);
                $contents->title = $matches[1];
            }
            // Content has text or named modality plus an image.
            if (preg_match('/(.*)(<img.*)/', $content, $matches)) {
                $content = $matches[1];
            } else {
                // Just an image.
                return $contents;
            }
        }
        // Check for score value first (used e.g. by personality test feature).
        $r = preg_match_all("/^(\d{1,2}=)(.*)$/", $content, $matches);
        if ($r) {
            $content = $matches[2][0];
        }
        // Look for named modalities. A double colon :: separates modname from display text.
        $contents->text = $content;
        if ($pos = strpos($content, '::')) {
            $contents->text = substr($content, $pos + 2);
            $contents->modname = substr($content, 0, $pos);
        }
        return $contents;
    }

    /**
     * Return the next unique HTML id for a rendered choice option.
     *
     * @return string An id of the form auto-rbNNNN, unique within the current request.
     */
    protected static function next_choice_id(): string {
        return 'auto-rb' . sprintf('%04d', ++self::$choiceidcounter);
    }

    /**
     * Returns an array of dependency options for the question as an array of id value / display value pairs. Override in specific
     * question types that support this differently.
     * @return array An array of valid pair options.
     */
    protected function get_dependency_options() {
        $options = [];
        if ($this->allows_dependents() && $this->has_choices()) {
            foreach ($this->choices as $key => $choice) {
                $contents = self::parse_choice_content($choice->content);
                if (!empty($contents->modname)) {
                    $choice->content = $contents->modname;
                } else if (!empty($contents->title)) {
                    // Must be an image; use its title for the dropdown list.
                    $choice->content = format_string($contents->title);
                } else {
                    $choice->content = format_string($contents->text);
                }
                $options[$this->id() . ',' . $key] = $this->name() . '->' . $choice->content;
            }
        }
        return $options;
    }

    /**
     * Return true if all dependencies or this question have been fulfilled, or there aren't any.
     * @param int $rid The response ID to check.
     * @param array $questions An array containing all possible parent question objects.
     * @return bool
     */
    public function dependency_fulfilled($rid, $questions) {
        if (!$this->has_dependencies()) {
            $fulfilled = true;
        } else {
            foreach ($this->dependencies as $dependency) {
                $choicematches = $questions[$dependency->dependquestionid]->response_has_choice($rid, $dependency->dependchoiceid);

                // Note: dependencies are sorted, first all and-dependencies, then or-dependencies.
                if ($dependency->dependandor == 'and') {
                    $dependencyandfulfilled = false;
                    // This answer given.
                    if (($dependency->dependlogic == 1) && $choicematches) {
                        $dependencyandfulfilled = true;
                    }

                    // This answer NOT given.
                    if (($dependency->dependlogic == 0) && !$choicematches) {
                        $dependencyandfulfilled = true;
                    }

                    // Something mandatory not fulfilled? Stop looking and continue to next question.
                    if ($dependencyandfulfilled == false) {
                        break;
                    }

                    // In case we have no or-dependencies.
                    $dependencyorfulfilled = true;
                }

                // Note: dependencies are sorted, first all and-dependencies, then or-dependencies.
                if ($dependency->dependandor == 'or') {
                    $dependencyorfulfilled = false;
                    // To reach this point, the and-dependencies have all been fultilled or do not exist, so set them ok.
                    $dependencyandfulfilled = true;
                    // This answer given.
                    if (($dependency->dependlogic == 1) && $choicematches) {
                        $dependencyorfulfilled = true;
                    }

                    // This answer NOT given.
                    if (($dependency->dependlogic == 0) && !$choicematches) {
                        $dependencyorfulfilled = true;
                    }

                    // Something fulfilled? A single match is sufficient so continue to next question.
                    if ($dependencyorfulfilled == true) {
                        break;
                    }
                }
            }
            $fulfilled = ($dependencyandfulfilled && $dependencyorfulfilled);
        }
        return $fulfilled;
    }

    /**
     * Return the responsetype table for this question.
     * @return string
     */
    public function response_table() {
        return $this->responsetype->response_table();
    }

    /**
     * Return true if the specified response for this question contains the specified choice.
     * @param int $rid
     * @param int $choiceid
     * @return bool
     */
    public function response_has_choice($rid, $choiceid) {
        global $DB;
        $choiceval = $this->responsetype->transform_choiceid($choiceid);
        return $DB->record_exists(
            $this->response_table(),
            ['responseid' => $rid, 'questionid' => $this->id(), 'choiceid' => $choiceval]
        );
    }

    /**
     * Insert response data method.
     * @param \stdClass $responsedata All of the responsedata.
     * @return bool
     */
    public function insert_response($responsedata) {
        if (
            isset($this->responsetype) && is_object($this->responsetype) &&
            is_subclass_of($this->responsetype, '\\mod_questionnaire\\local\\response\\responsetype')
        ) {
            return $this->responsetype->insert_response($responsedata);
        } else {
            return false;
        }
    }

    /**
     * Get results data method.
     * @param array|bool $rids
     * @return array|false
     */
    public function get_results($rids = false) {
        if (
            isset($this->responsetype) && is_object($this->responsetype) &&
            is_subclass_of($this->responsetype, '\\mod_questionnaire\\local\\response\\responsetype')
        ) {
            return $this->responsetype->get_results($rids);
        } else {
            return false;
        }
    }

    /**
     * Display results method.
     * @param bool $rids
     * @param string $sort
     * @param bool $anonymous
     * @param int|null $currentgroupid Active group filter id for staff respondent-link URLs.
     * @return false|string
     */
    public function display_results($rids = false, $sort = '', $anonymous = false, ?int $currentgroupid = null) {
        if (
            isset($this->responsetype) && is_object($this->responsetype) &&
            is_subclass_of($this->responsetype, '\\mod_questionnaire\\local\\response\\responsetype')
        ) {
            return $this->responsetype->display_results($rids, $sort, $anonymous, $currentgroupid);
        } else {
            return false;
        }
    }

    /**
     * Add a notification.
     * @param string $message
     */
    public function add_notification($message) {
        $this->notifications[] = $message;
    }

    /**
     * Get any notifications.
     * @return array | boolean The notifications array or false.
     */
    public function get_notifications() {
        if (empty($this->notifications)) {
            return false;
        } else {
            return $this->notifications;
        }
    }

    /**
     * Sets the print status of the page.
     *
     * @param bool $isprint Optional. Defaults to false. If true, sets the page as a print page.
     */
    public function set_isprint(bool $isprint = false) {
        $this->isprint = $isprint;
    }

    /**
     * Retrieves the print status of the page.
     *
     * @return bool True if the page is a print page, otherwise false.
     */
    public function get_isprint(): bool {
        return (bool) $this->isprint;
    }

    /**
     * Each question type must define its response class.
     * @return object The response object based off of questionnaire_response_base.
     */
    abstract protected function responseclass();

    /**
     * True if question type allows responses.
     * @return bool
     */
    public function supports_responses() {
        return !empty($this->responseclass());
    }

    /**
     * True if question type supports feedback options. False by default.
     * @return bool
     */
    public function supports_feedback() {
        return false;
    }

    /**
     * True if question type supports feedback scores and weights. Same as supports_feedback() by default.
     * @return bool
     */
    public function supports_feedback_scores() {
        return $this->supports_feedback();
    }

    /**
     * Override and return false if a number should not be rendered for this question in any context.
     * @return bool
     */
    public function is_numbered() {
        return true;
    }

    /**
     * True if the question supports feedback and has valid settings for feedback. Override if the default logic is not enough.
     * @return bool
     */
    public function valid_feedback() {
        if ($this->supports_feedback() && $this->has_choices() && $this->required() && !empty($this->name())) {
            foreach ($this->choices as $choice) {
                if ($choice->value != null) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Provide the feedback scores for all requested response id's. This should be provided only by questions that provide feedback.
     * @param array $rids
     * @return array|bool
     */
    public function get_feedback_scores(array $rids) {
        if (
            $this->valid_feedback() && isset($this->responsetype) && is_object($this->responsetype) &&
            is_subclass_of($this->responsetype, '\\mod_questionnaire\\local\\response\\responsetype')
        ) {
            return $this->responsetype->get_feedback_scores($rids);
        } else {
            return false;
        }
    }

    /**
     * Get the maximum score possible for feedback if appropriate. Override if default behaviour is not correct.
     * @return int|bool
     */
    public function get_feedback_maxscore() {
        if ($this->valid_feedback()) {
            $maxscore = 0;
            foreach ($this->choices as $choice) {
                if (isset($choice->value) && ($choice->value != null)) {
                    if ($choice->value > $maxscore) {
                        $maxscore = $choice->value;
                    }
                }
            }
        } else {
            $maxscore = false;
        }
        return $maxscore;
    }

    /**
     * Check question's form data for complete response.
     * @param \stdClass $responsedata The data entered into the response.
     * @return bool
     */
    public function response_complete($responsedata) {
        if (is_a($responsedata, 'mod_questionnaire\local\response\response')) {
            // If $responsedata is a response object, look through the answers.
            if (isset($responsedata->answers[$this->id()]) && !empty($responsedata->answers[$this->id()])) {
                $answer = reset($responsedata->answers[$this->id()]);
                if (
                    !empty($answer->choiceid) && isset($this->choices[$answer->choiceid]) &&
                    $this->choices[$answer->choiceid]->is_other_choice()
                ) {
                    $answered = !empty($answer->value);
                } else {
                    // A value of '0' is an answer, as it is for webform data.
                    $answered = (!empty($answer->choiceid) || ((string)($answer->value ?? '') !== ''));
                }
            } else {
                $answered = false;
            }
        } else {
            // If $responsedata is webform data, check that its not empty.
            $answered = isset($responsedata->{'q' . $this->id()}) && ($responsedata->{'q' . $this->id()} != '');
        }
        return !($this->required() && (empty($this->deleted())) && !$answered);
    }

    /**
     * Check question's form data for valid response. Override this if type has specific format requirements.
     * @param \stdClass $responsedata The data entered into the response.
     * @return bool
     */
    public function response_valid($responsedata) {
        return true;
    }

    /**
     * Update data record from object or optional question data.
     * @param \stdClass $questionrecord An object with all updated question record data.
     * @param bool $updatechoices True if choices should also be updated.
     */
    public function update($questionrecord = null, $updatechoices = true) {
        if ($questionrecord !== null) {
            $this->record->from_record($questionrecord);
        }
        $this->record->update();

        if ($updatechoices && $this->has_choices()) {
            $this->update_choices();
        }
    }

    /**
     * Add the question to the database from supplied arguments.
     * @param \stdClass $questionrecord The required data for adding the question.
     * @param array|null $choicerecords An array of choice records with 'content' and 'value' properties.
     * @param bool|null $calcposition Whether or not to calculate the next available position in the survey.
     */
    public function add($questionrecord, ?array $choicerecords = null, ?bool $calcposition = true) {
        // Create new question.
        if ($calcposition) {
            // Set the position to the end.
            $questionrecord->position = \mod_questionnaire\local\db\question_record::max_active_position_for_survey(
                (int) $questionrecord->surveyid
            ) + 1;
        }

        // Make sure we add all necessary data.
        if (!isset($questionrecord->typeid) || empty($questionrecord->typeid)) {
            $questionrecord->typeid = $this->typeid();
        }

        $questionpersistent = new \mod_questionnaire\local\db\question_record(0, $questionrecord);
        $questionpersistent->save();
        // Adopt the freshly-saved persistent as this question's backing record so
        // subsequent mutations and accessors are in sync without an extra DB read.
        $this->record = $questionpersistent;
        $this->qid = $questionpersistent->get('id');

        if ($this->has_choices() && !empty($choicerecords)) {
            foreach ($choicerecords as $choicerecord) {
                $choicerecord->questionid = $this->qid;
                $this->add_choice($choicerecord);
            }
        }
    }

    /**
     * Update all choices.
     * @return bool
     */
    public function update_choices() {
        $retvalue = true;
        if ($this->has_choices() && isset($this->choices)) {
            // Need to fix this messed-up qid/id issue.
            if (isset($this->qid) && ($this->qid > 0)) {
                $qid = $this->qid;
            } else {
                $qid = $this->id();
            }
            foreach ($this->choices as $key => $choice) {
                $choicerecord = new \stdClass();
                $choicerecord->id = $key;
                $choicerecord->questionid = $qid;
                $choicerecord->content = $choice->content;
                $choicerecord->value = $choice->value;
                $retvalue &= $this->update_choice($choicerecord);
            }
        }
        return $retvalue;
    }

    /**
     * Update the choice with the choicerecord.
     * @param \stdClass $choicerecord
     * @return bool
     */
    public function update_choice($choicerecord) {
        $choicepersistent = \mod_questionnaire\local\db\choice_record::get_record(['id' => $choicerecord->id]);
        if (!$choicepersistent) {
            return false;
        }
        $choicepersistent->set('questionid', $choicerecord->questionid);
        $choicepersistent->set('content', $choicerecord->content);
        $choicepersistent->set('value', $choicerecord->value ?? null);
        $choicepersistent->save();
        return true;
    }

    /**
     * Add a new choice to the database.
     * @param \stdClass $choicerecord
     * @return bool
     */
    public function add_choice($choicerecord) {
        $choicepersistent = new \mod_questionnaire\local\db\choice_record(0, $choicerecord);
        $choicepersistent->save();
        $cid = $choicepersistent->get('id');
        if ($cid) {
            $this->choices[$cid] = new \stdClass();
            $this->choices[$cid]->content = $choicerecord->content;
            $this->choices[$cid]->value = $choicerecord->value ?? null;
            return true;
        }
        return false;
    }

    /**
     * Create a copy of this question, with its choices, in a survey.
     *
     * The copy's choices are added in the same order as this question's choices. A question type that stores
     * other data of its own should override this, call it, and then copy that data.
     *
     * @param int $surveyid The survey the copy belongs to.
     * @param int $position The copy's position in that survey.
     * @return question The copy.
     */
    public function duplicate(int $surveyid, int $position): question {
        $data = $this->record->to_record();
        unset($data->id);
        $data->surveyid = $surveyid;
        $data->position = $position;
        $record = new question_record(0, $data);
        $record->create();

        $copy = self::question_builder($record->get('typeid'), (int)$record->get('id'), $this->context);
        foreach ($this->choices as $choice) {
            $copy->add_choice((object)['questionid' => $copy->id(), 'content' => $choice->content, 'value' => $choice->value]);
        }
        return $copy;
    }

    /**
     * Delete the choice from the question object and the database.
     * @param int|\stdClass $choice Either the integer id of the choice, or the choice record.
     */
    public function delete_choice($choice) {
        $retvalue = true;
        if (is_int($choice)) {
            $cid = $choice;
        } else {
            $cid = $choice->id;
        }
        if (\mod_questionnaire\local\question\choice::delete_from_db_by_id($cid)) {
            unset($this->choices[$cid]);
        } else {
            $retvalue = false;
        }
        return $retvalue;
    }

    /**
     * Insert extradata field into db. This will be stored as a string. If a question needs a different format, override this.
     * @param string $extradata
     * @return bool
     */
    public function insert_extradata($extradata) {
        $this->record->set('extradata', $extradata);
        return $this->record->update();
    }

    /**
     * Update the dependency record.
     * @param \stdClass $dependencyrecord
     * @return bool
     */
    public function update_dependency($dependencyrecord) {
        $deppersistent = \mod_questionnaire\local\db\dependency_record::get_record(['id' => $dependencyrecord->id]);
        if (!$deppersistent) {
            return false;
        }
        $deppersistent->set('questionid', $dependencyrecord->questionid);
        $deppersistent->set('surveyid', $dependencyrecord->surveyid);
        $deppersistent->set('dependquestionid', $dependencyrecord->dependquestionid);
        $deppersistent->set('dependchoiceid', $dependencyrecord->dependchoiceid);
        $deppersistent->set('dependlogic', $dependencyrecord->dependlogic);
        $deppersistent->set('dependandor', $dependencyrecord->dependandor);
        $deppersistent->save();
        return true;
    }

    /**
     * Add a dependency record.
     * @param \stdClass $dependencyrecord
     * @return bool
     */
    public function add_dependency($dependencyrecord) {
        $deppersistent = new \mod_questionnaire\local\db\dependency_record(0, $dependencyrecord);
        $deppersistent->save();
        $did = $deppersistent->get('id');
        if ($did) {
            $this->dependencies[$did] = new \stdClass();
            $this->dependencies[$did]->dependquestionid = $dependencyrecord->dependquestionid;
            $this->dependencies[$did]->dependchoiceid = $dependencyrecord->dependchoiceid;
            $this->dependencies[$did]->dependlogic = $dependencyrecord->dependlogic;
            $this->dependencies[$did]->dependandor = $dependencyrecord->dependandor;
            return true;
        }
        return false;
    }

    /**
     * Delete the dependency from the question object and the database.
     * @param int|\stdClass $dependency Either the integer id of the dependency, or the dependency record.
     */
    public function delete_dependency($dependency) {
        if (is_int($dependency)) {
            $did = $dependency;
        } else {
            $did = $dependency->id;
        }
        $deppersistent = \mod_questionnaire\local\db\dependency_record::get_record(['id' => $did]);
        if ($deppersistent) {
            $deppersistent->delete();
            unset($this->dependencies[$did]);
            return true;
        }
        return false;
    }

    /**
     * Set the question required field in the object and database.
     * @param bool $required Whether question should be required or not.
     */
    public function set_required($required) {
        $rval = $required ? 'y' : 'n';
        $this->record->set('required', $rval);
        return $this->record->update();
    }

    /**
     * Question specific display method.
     * @param \stdClass $formdata
     * @param array $descendantsdata
     * @param bool $blankquestionnaire
     *
     */
    abstract protected function question_survey_display($formdata, $descendantsdata, $blankquestionnaire);

    /**
     * Question specific response display method.
     * @param \stdClass $data
     *
     */
    abstract protected function response_survey_display($data);

    /**
     * Override and return a form template if provided. Output of question_survey_display is iterpreted based on this.
     * @return bool|string
     */
    public function question_template() {
        return false;
    }

    /**
     * Override and return a form template if provided. Output of response_survey_display is iterpreted based on this.
     * @return bool|string
     */
    public function response_template() {
        return false;
    }

    /**
     * Override and return a form template if provided. Output of results_output is iterpreted based on this.
     * @param bool $pdf
     * @return bool|string
     */
    public function results_template(bool $pdf = false) {
        if (
            isset($this->responsetype) && is_object($this->responsetype) &&
            is_subclass_of($this->responsetype, '\\mod_questionnaire\\local\\response\\responsetype')
        ) {
            return $this->responsetype->results_template($pdf);
        } else {
            return false;
        }
    }

    /**
     * Get the output for question renderers / templates.
     *
     * @param \mod_questionnaire\local\response\response|\stdClass $response The response object or form data.
     * @param bool $blankquestionnaire Whether the questionnaire is blank.
     * @param array $dependants Array of all questions/choices depending on this question.
     * @param int|string $qnum The question number.
     * @param \questionnaire|null $questionnaire The parent questionnaire object.
     * @param bool $individualresponse True when rendering a single individual response (mybyresponse / individualresp).
     * @return \stdClass The output object for rendering.
     */
    public function question_output(
        $response,
        $blankquestionnaire,
        $dependants = [],
        $qnum = '',
        $questionnaire = null,
        bool $individualresponse = false
    ): stdClass {
        $this->questionnaire = $questionnaire;
        $pagetags = $this->questionstart_survey_display($qnum, $response, $questionnaire, $individualresponse);
        $pagetags->qformelement = $this->question_survey_display($response, $dependants, $blankquestionnaire);
        return $pagetags;
    }

    /**
     * Get the output for question renderers / templates.
     * @param \mod_questionnaire\local\response\response $response
     * @param string $qnum
     * @param \questionnaire|null $questionnaire The parent questionnaire object.
     * @param bool $individualresponse True when rendering a single individual response (mybyresponse / individualresp).
     * @return \stdClass
     */
    public function response_output($response, $qnum = '', $questionnaire = null, bool $individualresponse = false) {
        $pagetags = $this->questionstart_survey_display($qnum, $response, $questionnaire, $individualresponse, true);
        $pagetags->qformelement = $this->response_survey_display($response);
        return $pagetags;
    }

    /**
     * Get the output for the start of the questions in a survey.
     * @param int $qnum
     * @param response $response
     * @param questionnaire|null $questionnaire The parent questionnaire object.
     * @param bool $individualresponse True when rendering a single individual response (mybyresponse / individualresp).
     * @param bool $readonly True when rendering a submitted response for review — required markers are suppressed.
     * @return \stdClass
     */
    public function questionstart_survey_display(
        $qnum,
        $response = null,
        $questionnaire = null,
        bool $individualresponse = false,
        bool $readonly = false
    ): stdClass {
        global $PAGE;

        $pagetags = new \stdClass();
        $pagetype = $PAGE->pagetype;
        $skippedclass = '';
        // If no questions autonumbering.
        $nonumbering = false;
        if ($questionnaire !== null && !$questionnaire->questions_autonumbered()) {
            $qnum = '';
            $nonumbering = true;
        }

        // For now, check what the response type is until we've got it all refactored.
        if ($response instanceof \mod_questionnaire\local\response\response) {
            $skippedquestion = !isset($response->answers[$this->id()]);
        } else {
            $skippedquestion = !empty($response) && !isset($response->{'q' . $this->id()});
        }

        // If we are on report page and this questionnaire has dependquestions and this question was skipped.
        if (
            ($pagetype == 'mod-questionnaire-myreport' || $pagetype == 'mod-questionnaire-report') &&
            ($nonumbering == false) && !empty($this->dependencies) && $skippedquestion
        ) {
            $skippedclass = ' unselected';
            $qnum = '<span class="' . $skippedclass . '">(' . $qnum . ')</span>';
        }
        // In preview mode, hide children questions that have not been answered.
        // In report mode, If questionnaire is set to no numbering,
        // also hide answers to questions that have not been answered.
        $displayclass = 'qn-container';
        if (
            $questionnaire !== null &&
            (
                $pagetype == 'mod-questionnaire-preview' ||
                ($nonumbering && $individualresponse)
            )
        ) {
            // This needs to be done to ensure all dependency data is loaded.
            // TODO - Perhaps this should be a function called by the questionnaire after it loads all questions?
            $questionnaire->load_parents($this);
            $pagetags->dependencylist = $PAGE->get_renderer('mod_questionnaire')
                ->get_dependency_html($this->id(), $this->dependencies);
        }

        $pagetags->fieldset = (object)['id' => $this->id(), 'class' => $displayclass];

        // Do not display the info box for the label question type.
        if ($this->typeid() != QUESSECTIONTEXT) {
            if (!$nonumbering) {
                $pagetags->qnum = $qnum;
            }
            $required = '';
            // A required marker is meaningless on a read-only review of a submitted response.
            if ($this->required() && !$readonly) {
                $required = html_writer::tag('span', get_string('required', 'questionnaire'), ['class' => 'accesshide']);
                $required .= html_writer::tag(
                    'span',
                    '*',
                    ['class' => 'qn-required', 'title' => get_string('required', 'questionnaire'), 'aria-hidden' => 'true']
                );
            }
            $pagetags->required = $required;
        }
        // If question text is "empty", i.e. 2 non-breaking spaces were inserted, empty it.
        if ($this->content() == '<p>  </p>') {
            $this->set_content('');
        }
        $pagetags->skippedclass = $skippedclass;
        if ($this->typeid() == QUESNUMERIC || $this->typeid() == QUESTEXT || $this->typeid() == QUESSLIDER) {
            $pagetags->label = (object)['for' => self::qtypename($this->typeid()) . $this->id()];
        } else if ($this->typeid() == QUESDROP) {
            $pagetags->label = (object)['for' => self::qtypename($this->typeid()) . $this->name()];
        } else if ($this->typeid() == QUESESSAY) {
            $pagetags->label = (object)['for' => 'q' . $this->id()];
        }
        $content = file_rewrite_pluginfile_urls(
            $this->content(),
            'pluginfile.php',
            $this->context->id,
            'mod_questionnaire',
            'question',
            $this->id()
        );
        $options = ['para' => false, 'filter' => true, 'context' => $this->context, 'overflowdiv' => true];
        $pagetags->qcontent = $this->format_content($content, $options);
        $this->qlegend = strip_tags($content);
        $pagetags->qlegend = $this->qlegend;

        return $pagetags;
    }

    // This section contains functions for editing the specific question types.
    // There are required methods that must be implemented, and helper functions that can be used.

    // Required functions that can be overridden by the question type.

    /**
     * Override this, or any of the internal methods, to provide specific form data for editing the question type.
     * The structure of the elements here is the default layout for the question form.
     * @param edit_question_form $form The main moodleform object.
     * @param \mod_questionnaire\questionnaire $questionnaire The questionnaire being edited.
     * @return bool
     */
    public function edit_form(edit_question_form $form, \mod_questionnaire\questionnaire $questionnaire) {
        $mform =& $form->_form;
        $this->form_header($mform);
        $this->form_name($mform);
        $this->form_required($mform);
        $this->form_length($mform);
        $this->form_precise($mform);
        $this->form_question_text($mform, ($form->_customdata['modcontext'] ?? ''));

        if ($this->has_choices()) {
            // This is used only by the question editing form.
            $this->allchoices = $this->form_choices($mform);
        }

        $this->form_extradata($mform);

        // Added for advanced dependencies, parameter $editformobject is needed to use repeat_elements.
        if ($questionnaire->navigate() > 0) {
            $this->form_dependencies($form, $questionnaire->questions());
        }

        // Exclude the save/cancel buttons from any collapsing sections.
        $mform->closeHeaderBefore('buttonar');

        // Hidden fields.
        $mform->addElement('hidden', 'id', 0);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'qid', 0);
        $mform->setType('qid', PARAM_INT);
        $mform->addElement('hidden', 'sid', 0);
        $mform->setType('sid', PARAM_INT);
        $mform->addElement('hidden', 'typeid', $this->typeid());
        $mform->setType('typeid', PARAM_INT);
        $mform->addElement('hidden', 'action', 'question');
        $mform->setType('action', PARAM_ALPHA);

        // Buttons.
        $buttonarray[] = &$mform->createElement('submit', 'submitbutton', get_string('savechanges'));
        if (isset($this->qid)) {
            $buttonarray[] = &$mform->createElement('submit', 'makecopy', get_string('saveasnew', 'questionnaire'));
        }
        $buttonarray[] = &$mform->createElement('cancel');
        $mform->addGroup($buttonarray, 'buttonar', '', [' '], false);

        return true;
    }

    /**
     * Add the form header.
     * @param \MoodleQuickForm $mform
     * @param string $helpname
     */
    protected function form_header(\MoodleQuickForm $mform, $helpname = '') {
        // Display different messages for new question creation and existing question modification.
        if (isset($this->qid) && !empty($this->qid)) {
            $header = get_string('editquestion', 'questionnaire', question_type::display_name($this->typeid()));
        } else {
            $header = get_string('addnewquestion', 'questionnaire', question_type::display_name($this->typeid()));
        }
        if (empty($helpname)) {
            $helpname = $this->helpname();
        }

        $mform->addElement('header', 'questionhdredit', $header);
        $mform->addHelpButton('questionhdredit', $helpname, 'questionnaire');
    }

    /**
     * Add the form name field.
     * @param \MoodleQuickForm $mform
     * @return \MoodleQuickForm
     */
    protected function form_name(\MoodleQuickForm $mform) {
        $mform->addElement(
            'text',
            'name',
            get_string('optionalname', 'questionnaire'),
            ['size' => '30', 'maxlength' => '30']
        );
        $mform->setType('name', PARAM_TEXT);
        $mform->addHelpButton('name', 'optionalname', 'questionnaire');
        return $mform;
    }

    /**
     * Add the form required field.
     * @param \MoodleQuickForm $mform
     * @return \MoodleQuickForm
     */
    protected function form_required(\MoodleQuickForm $mform) {
        $reqgroup = [];
        $reqgroup[] =& $mform->createElement('radio', 'required', '', get_string('yes'), 'y');
        $reqgroup[] =& $mform->createElement('radio', 'required', '', get_string('no'), 'n');
        $mform->addGroup($reqgroup, 'reqgroup', get_string('required', 'questionnaire'), ' ', false);
        $mform->addHelpButton('reqgroup', 'required', 'questionnaire');
        return $mform;
    }

    /**
     * Return the length form element.
     * @param \MoodleQuickForm $mform
     * @param string $helpname
     */
    protected function form_length(\MoodleQuickForm $mform, $helpname = '') {
        self::form_length_text($mform, $helpname);
    }

    /**
     * Return the precision form element.
     * @param \MoodleQuickForm $mform
     * @param string $helpname
     */
    protected function form_precise(\MoodleQuickForm $mform, $helpname = '') {
        self::form_precise_text($mform, $helpname);
    }

    /**
     * Determine form dependencies.
     * @param \MoodleQuickForm $form The moodle form to add elements to.
     * @param array $questions
     * @return bool
     */
    protected function form_dependencies($form, $questions) {
        // Create a new area for multiple dependencies.
        $mform = $form->_form;
        $position = ($this->position() !== 0) ? $this->position() : count($questions) + 1;
        $dependencies = [];
        $dependencies[''][0] = get_string('choosedots');
        foreach ($questions as $question) {
            if (
                ($question->position() < $position) && !empty($question->name()) &&
                !empty($dependopts = $question->get_dependency_options())
            ) {
                $dependencies[$question->name()] = $dependopts;
            }
        }

        $children = [];
        if (isset($this->qid)) {
            // Use also for the delete dialogue later.
            foreach ($questions as $questionlistitem) {
                if ($questionlistitem->has_dependencies()) {
                    foreach ($questionlistitem->dependencies as $key => $outerdependencies) {
                        if ($outerdependencies->dependquestionid == $this->qid) {
                            $children[$key] = $outerdependencies;
                        }
                    }
                }
            }
        }

        if (count($dependencies) > 1) {
            $mform->addElement('header', 'dependencies_hdr', get_string('dependencies', 'questionnaire'));
            $mform->setExpanded('dependencies_hdr');
            $mform->closeHeaderBefore('qst_and_choices_hdr');

            $dependenciescountand = 0;
            $dependenciescountor = 0;

            foreach ($this->dependencies as $dependency) {
                if ($dependency->dependandor == "and") {
                    $dependenciescountand++;
                } else if ($dependency->dependandor == "or") {
                    $dependenciescountor++;
                }
            }

            /* I decided to allow changing dependencies of parent questions, because forcing the editor to remove dependencies
             * bottom up, starting at the lowest child question is a pain for large questionnaires.
             * So the following "if" becomes the default and the else-branch is completely commented.
             * TODO Since the best way to get the list of child questions is currently to click on delete (and choose not to
             * delete), one might consider to list the child questions in addition here.
             */

            // Area for "must"-criteria.
            $mform->addElement(
                'static',
                'mandatory',
                '',
                '<div class="dimmed_text">' . get_string('mandatory', 'questionnaire') . '</div>'
            );
            $selectand = $mform->createElement(
                'select',
                'dependlogic_and',
                get_string('condition', 'questionnaire'),
                [
                    get_string('answernotgiven', 'questionnaire'),
                    get_string('answergiven', 'questionnaire'),
                ]
            );
            $selectand->setSelected('1');
            $groupitemsand = [];
            $groupitemsand[] =& $mform->createElement(
                'selectgroups',
                'dependquestions_and',
                get_string('parent', 'questionnaire'),
                $dependencies
            );
            $groupitemsand[] =& $selectand;
            $groupand = $mform->createElement(
                'group',
                'selectdependencies_and',
                get_string('dependquestion', 'questionnaire'),
                $groupitemsand,
                ' ',
                false
            );
            $form->repeat_elements(
                [$groupand],
                $dependenciescountand + 1,
                [],
                'numdependencies_and',
                'adddependencies_and',
                2,
                null,
                true
            );

            // Area for "can"-criteria.
            $mform->addElement(
                'static',
                'optional',
                '',
                '<div class="dimmed_text">' . get_string('optional', 'questionnaire') . '</div>'
            );
            $selector = $mform->createElement(
                'select',
                'dependlogic_or',
                get_string('condition', 'questionnaire'),
                [
                    get_string('answernotgiven', 'questionnaire'),
                    get_string('answergiven', 'questionnaire'),
                ]
            );
            $selector->setSelected('1');
            $groupitemsor = [];
            $groupitemsor[] =& $mform->createElement(
                'selectgroups',
                'dependquestions_or',
                get_string('parent', 'questionnaire'),
                $dependencies
            );
            $groupitemsor[] =& $selector;
            $groupor = $mform->createElement(
                'group',
                'selectdependencies_or',
                get_string('dependquestion', 'questionnaire'),
                $groupitemsor,
                ' ',
                false
            );
            $form->repeat_elements(
                [$groupor],
                $dependenciescountor + 1,
                [],
                'numdependencies_or',
                'adddependencies_or',
                2,
                null,
                true
            );
        }
        return true;
    }

    /**
     * Return the question text element.
     * @param \MoodleQuickForm $mform
     * @param string $context
     * @return \MoodleQuickForm
     */
    protected function form_question_text(\MoodleQuickForm $mform, $context) {
        $editoroptions = ['maxfiles' => EDITOR_UNLIMITED_FILES, 'trusttext' => true, 'context' => $context];
        $mform->addElement('editor', 'content', get_string('text', 'questionnaire'), null, $editoroptions);
        $mform->setType('content', PARAM_RAW);
        $mform->addRule('content', null, 'required', null, 'client');
        return $mform;
    }

    /**
     * Add the choices to the form.
     * @param \MoodleQuickForm $mform
     * @return string
     */
    protected function form_choices(\MoodleQuickForm $mform) {
        if ($this->has_choices()) {
            $numchoices = count($this->choices);
            $allchoices = '';
            foreach ($this->choices as $choice) {
                if (!empty($allchoices)) {
                    $allchoices .= "\n";
                }
                $allchoices .= $choice->content;
            }

            $helpname = $this->helpname();

            $mform->addElement('html', '<div class="qoptcontainer">');
            $options = ['wrap' => 'virtual', 'class' => 'qopts'];
            $mform->addElement('textarea', 'allchoices', get_string('possibleanswers', 'questionnaire'), $options);
            $mform->setType('allchoices', PARAM_RAW);
            $mform->addRule('allchoices', null, 'required', null, 'client');
            $mform->addHelpButton('allchoices', $helpname, 'questionnaire');
            $mform->addElement('html', '</div>');
            $mform->addElement('hidden', 'num_choices', $numchoices);
            $mform->setType('num_choices', PARAM_INT);
        }
        return $allchoices;
    }

    /**
     * Override if the question uses the extradata field.
     * @param \MoodleQuickForm $mform
     * @param string $helpname
     * @return \MoodleQuickForm
     */
    protected function form_extradata(\MoodleQuickForm $mform, $helpname = '') {
        $mform->addElement('hidden', 'extradata');
        $mform->setType('extradata', PARAM_INT);
        return $mform;
    }

    // Helper functions for commonly used editing functions.

    /**
     * Add the length element as hidden.
     * @param \MoodleQuickForm $mform
     * @param int $value
     * @return \MoodleQuickForm
     */
    public static function form_length_hidden(\MoodleQuickForm $mform, $value = 0) {
        $mform->addElement('hidden', 'length', $value);
        $mform->setType('length', PARAM_INT);
        return $mform;
    }

    /**
     * Add the length element as text.
     * @param \MoodleQuickForm $mform
     * @param string $helpname
     * @param int $value
     * @return \MoodleQuickForm
     */
    public static function form_length_text(\MoodleQuickForm $mform, $helpname = '', $value = 0) {
        $mform->addElement('text', 'length', get_string($helpname, 'questionnaire'), ['size' => '1'], $value);
        $mform->setType('length', PARAM_INT);
        if (!empty($helpname)) {
            $mform->addHelpButton('length', $helpname, 'questionnaire');
        }
        return $mform;
    }

    /**
     * Add the precise element as hidden.
     * @param \MoodleQuickForm $mform
     * @param int $value
     * @return \MoodleQuickForm
     */
    public static function form_precise_hidden(\MoodleQuickForm $mform, $value = 0) {
        $mform->addElement('hidden', 'precise', $value);
        $mform->setType('precise', PARAM_INT);
        return $mform;
    }

    /**
     * Add the precise element as text.
     * @param \MoodleQuickForm $mform
     * @param string $helpname
     * @param int $value
     * @return \MoodleQuickForm
     * @throws \coding_exception
     */
    public static function form_precise_text(\MoodleQuickForm $mform, $helpname = '', $value = 0) {
        $mform->addElement('text', 'precise', get_string($helpname, 'questionnaire'), ['size' => '1']);
        $mform->setType('precise', PARAM_INT);
        if (!empty($helpname)) {
            $mform->addHelpButton('precise', $helpname, 'questionnaire');
        }
        return $mform;
    }

    /**
     * Create and update question data from the forms.
     * @param \stdClass $formdata
     * @param \mod_questionnaire\questionnaire $questionnaire
     */
    public function form_update($formdata, $questionnaire) {
        $this->form_preprocess_data($formdata);
        if (!empty($formdata->qid)) {
            // Update existing question.
            // Handle any attachments in the content.
            $formdata->itemid = $formdata->content['itemid'];
            $formdata->format = $formdata->content['format'];
            $formdata->content = $formdata->content['text'];
            $formdata->content = file_save_draft_area_files(
                $formdata->itemid,
                $questionnaire->context()->id,
                'mod_questionnaire',
                'question',
                $formdata->qid,
                ['subdirs' => true],
                $formdata->content
            );

            $fields = ['name', 'typeid', 'length', 'precise', 'required', 'content', 'extradata'];
            $questionrecord = new \stdClass();
            $questionrecord->id = $formdata->qid;
            foreach ($fields as $f) {
                if (isset($formdata->$f)) {
                    $questionrecord->$f = trim($formdata->$f);
                }
            }
            // The text and choices are trusted only when saved by a trusted user.
            $questionrecord->contenttrust = trusttext::flag($questionnaire->context());

            $this->update($questionrecord, false);

            if ($questionnaire->has_dependencies()) {
                $questionnaire->survey()->check_page_breaks();
            }
        } else {
            // Create new question:
            // Need to update any image content after the question is created, so create then update the content.
            // Never trust the posted survey id; new questions always belong to this questionnaire's survey.
            $formdata->surveyid = $questionnaire->surveyid();
            $fields = ['surveyid', 'name', 'typeid', 'length', 'precise', 'required', 'position', 'extradata'];
            $questionrecord = new \stdClass();
            foreach ($fields as $f) {
                if (isset($formdata->$f)) {
                    $questionrecord->$f = trim($formdata->$f);
                }
            }
            $questionrecord->content = '';

            $this->add($questionrecord);

            // Handle any attachments in the content.
            $formdata->itemid = $formdata->content['itemid'];
            $formdata->format = $formdata->content['format'];
            $formdata->content = $formdata->content['text'];
            $content = file_save_draft_area_files(
                $formdata->itemid,
                $questionnaire->context()->id,
                'mod_questionnaire',
                'question',
                $this->qid,
                ['subdirs' => true],
                $formdata->content
            );
            $this->record->set('content', $content);
            $this->record->set('contenttrust', trusttext::flag($questionnaire->context()));
            $this->record->update();
        }

        if ($this->has_choices()) {
            // Now handle any choice updates.
            $cidx = 0;
            if (isset($this->choices) && !isset($formdata->makecopy)) {
                $oldcount = count($this->choices);
                $echoice = reset($this->choices);
                $ekey = key($this->choices);
            } else {
                $oldcount = 0;
            }

            $newchoices = explode("\n", $formdata->allchoices);
            $nidx = 0;
            $newcount = count($newchoices);

            while (($nidx < $newcount) && ($cidx < $oldcount)) {
                if ($newchoices[$nidx] != $echoice->content) {
                    $choicerecord = new \stdClass();
                    $choicerecord->id = $ekey;
                    $choicerecord->questionid = $this->qid;
                    $choicerecord->content = trim($newchoices[$nidx]);
                    $r = preg_match_all("/^(\d{1,2})(=.*)$/", $newchoices[$nidx], $matches);
                    // This choice has been attributed a "score value" OR this is a rate question type.
                    if ($r) {
                        $newscore = $matches[1][0];
                        $choicerecord->value = $newscore;
                    } else {
                        // No score value for this choice.
                        $choicerecord->value = null;
                    }
                    $this->update_choice($choicerecord);
                }
                $nidx++;
                $echoice = next($this->choices);
                $ekey = key($this->choices);
                $cidx++;
            }

            while ($nidx < $newcount) {
                // New choices.
                $choicerecord = new \stdClass();
                $choicerecord->questionid = $this->qid;
                $choicerecord->content = trim($newchoices[$nidx]);
                $r = preg_match_all("/^(\d{1,2})(=.*)$/", $choicerecord->content, $matches);
                // This choice has been attributed a "score value" OR this is a rate question type.
                if ($r) {
                    $choicerecord->value = $matches[1][0];
                }
                $this->add_choice($choicerecord);
                $nidx++;
            }

            while ($cidx < $oldcount) {
                end($this->choices);
                $ekey = key($this->choices);
                $this->delete_choice($ekey);
                $cidx++;
            }
        }

        // Now handle the dependencies the same way as choices.
        // Shouldn't the MOODLE-API provide this case of insert/update/delete?.
        // First handle dependendies updates.
        if (!isset($formdata->fixed_deps)) {
            if ($this->has_dependencies() && !isset($formdata->makecopy)) {
                $oldcount = count($this->dependencies);
                $edependency = reset($this->dependencies);
                $ekey = key($this->dependencies);
            } else {
                $oldcount = 0;
            }

            $cidx = 0;
            $nidx = 0;

            // All 3 arrays in this object have the same length.
            if (isset($formdata->dependquestion)) {
                $newcount = count($formdata->dependquestion);
            } else {
                $newcount = 0;
            }
            while (($nidx < $newcount) && ($cidx < $oldcount)) {
                if (
                    $formdata->dependquestion[$nidx] != $edependency->dependquestionid ||
                    $formdata->dependchoice[$nidx] != $edependency->dependchoiceid ||
                    $formdata->dependlogic_cleaned[$nidx] != $edependency->dependlogic ||
                    $formdata->dependandor[$nidx] != $edependency->dependandor
                ) {
                    $dependencyrecord = new \stdClass();
                    $dependencyrecord->id = $ekey;
                    $dependencyrecord->questionid = $this->qid;
                    $dependencyrecord->surveyid = $this->surveyid();
                    $dependencyrecord->dependquestionid = $formdata->dependquestion[$nidx];
                    $dependencyrecord->dependchoiceid = $formdata->dependchoice[$nidx];
                    $dependencyrecord->dependlogic = $formdata->dependlogic_cleaned[$nidx];
                    $dependencyrecord->dependandor = $formdata->dependandor[$nidx];

                    $this->update_dependency($dependencyrecord);
                }
                $nidx++;
                $edependency = next($this->dependencies);
                $ekey = key($this->dependencies);
                $cidx++;
            }

            while ($nidx < $newcount) {
                // New dependencies.
                $dependencyrecord = new \stdClass();
                $dependencyrecord->questionid = $this->qid;
                $dependencyrecord->surveyid = $questionnaire->surveyid();
                $dependencyrecord->dependquestionid = $formdata->dependquestion[$nidx];
                $dependencyrecord->dependchoiceid = $formdata->dependchoice[$nidx];
                $dependencyrecord->dependlogic = $formdata->dependlogic_cleaned[$nidx];
                $dependencyrecord->dependandor = $formdata->dependandor[$nidx];

                $this->add_dependency($dependencyrecord);
                $nidx++;
            }

            while ($cidx < $oldcount) {
                end($this->dependencies);
                $ekey = key($this->dependencies);
                $this->delete_dependency($ekey);
                $cidx++;
            }
        }
    }

    /**
     * Any preprocessing of general data.
     * @param \stdClass $formdata
     * @return bool
     */
    protected function form_preprocess_data($formdata) {
        if ($this->has_choices()) {
            // Eliminate trailing blank lines.
            $formdata->allchoices = preg_replace("/(^[\r\n]*|[\r\n]+)[\s\t]*[\r\n]+/", "\n", $formdata->allchoices);
            // Trim to eliminate potential trailing carriage return.
            $formdata->allchoices = trim($formdata->allchoices);
            $this->form_preprocess_choicedata($formdata);
        }

        // Dependencies logic does not (yet) need preprocessing, might change with more complex conditions.
        // Check, if entries exist and whether they are not only 0 (form elements created but no value selected).
        if (
            isset($formdata->dependquestions_and) &&
            !(count(array_keys($formdata->dependquestions_and, 0, true)) == count($formdata->dependquestions_and))
        ) {
            for ($i = 0; $i < count($formdata->dependquestions_and); $i++) {
                $dependency = explode(",", $formdata->dependquestions_and[$i]);

                if ($dependency[0] != 0) {
                    $formdata->dependquestion[] = $dependency[0];
                    $formdata->dependchoice[] = $dependency[1];
                    $formdata->dependlogic_cleaned[] = $formdata->dependlogic_and[$i];
                    $formdata->dependandor[] = "and";
                }
            }
        }

        if (
            isset($formdata->dependquestions_or) &&
            !(count(array_keys($formdata->dependquestions_or, 0, true)) == count($formdata->dependquestions_or))
        ) {
            for ($i = 0; $i < count($formdata->dependquestions_or); $i++) {
                $dependency = explode(",", $formdata->dependquestions_or[$i]);

                if ($dependency[0] != 0) {
                    $formdata->dependquestion[] = $dependency[0];
                    $formdata->dependchoice[] = $dependency[1];
                    $formdata->dependlogic_cleaned[] = $formdata->dependlogic_or[$i];
                    $formdata->dependandor[] = "or";
                }
            }
        }
        return true;
    }

    /**
     * Override this function for question specific choice preprocessing.
     * @param \stdClass $formdata
     * @return false
     */
    protected function form_preprocess_choicedata($formdata) {
        if (empty($formdata->allchoices)) {
            throw new \moodle_exception('enterpossibleanswers', 'mod_questionnaire');
        }
        return false;
    }

    /**
     * True if question provides mobile support.
     * @return bool
     */
    public function supports_mobile() {
        return false;
    }

    /**
     * Override and return false if not supporting mobile app.
     * @param int $qnum
     * @param bool $autonum
     * @return \stdClass
     */
    public function mobile_question_display($qnum, $autonum = false) {
        $options = ['para' => false, 'filter' => true,
            'context' => $this->context, 'overflowdiv' => true];
        $mobiledata = (object)[
            'id' => $this->id(),
            'name' => $this->name(),
            'typeid' => $this->typeid(),
            'length' => $this->length(),
            'content' => $this->format_content(
                file_rewrite_pluginfile_urls(
                    $this->content(),
                    'pluginfile.php',
                    $this->context->id,
                    'mod_questionnaire',
                    'question',
                    $this->id()
                ),
                $options
            ),
            'content_stripped' => strip_tags($this->content()),
            'required' => $this->required() ? 1 : 0,
            'deleted' => $this->deleted(),
            'response_table' => $this->questiontype ? $this->questiontype->responsetable : null,
            'fieldkey' => $this->mobile_fieldkey(),
            'precise' => $this->precise(),
            'qnum' => $qnum,
            'errormessage' => get_string('required') . ': ' . $this->name(),
        ];
        $mobiledata->choices = $this->mobile_question_choices_display();

        if ($this->mobile_question_extradata_display()) {
            $mobiledata->extradata = json_decode($this->extradata());
        }
        if ($autonum) {
            $mobiledata->content = $qnum . '. ' . $mobiledata->content;
            $mobiledata->content_stripped = $qnum . '. ' . $mobiledata->content_stripped;
        }
        $mobiledata->responses = '';
        return $mobiledata;
    }

    /**
     * Override and return false if not supporting mobile app.
     * @return array
     */
    public function mobile_question_choices_display() {
        $choices = [];
        $cnum = 0;
        if ($this->has_choices()) {
            foreach ($this->choices as $choice) {
                $choices[$cnum] = clone($choice);
                $contents = self::parse_choice_content($choice->content);
                $choices[$cnum]->content = $this->format_content($contents->text . $contents->image);
                $cnum++;
            }
        }
        return $choices;
    }

    /**
     * Return a field key to be used by the mobile app.
     * @param int $choiceid
     * @return string
     */
    public function mobile_fieldkey($choiceid = 0) {
        $choicefield = '';
        if ($choiceid !== 0) {
            $choicefield = '_' . $choiceid;
        }
        return 'response_' . $this->typeid() . '_' . $this->id() . $choicefield;
    }

    /**
     * Return the mobile response data.
     * @param response $response
     * @return array
     */
    public function get_mobile_response_data($response) {
        $resultdata = [];
        if (isset($response->answers[$this->id()][0])) {
            $resultdata[$this->mobile_fieldkey()] = $response->answers[$this->id()][0]->value;
        } else {
            $resultdata[$this->mobile_fieldkey()] = false;
        }

        return $resultdata;
    }

    /**
     * True if question need extradata for mobile app.
     *
     * @return bool
     */
    public function mobile_question_extradata_display() {
        return false;
    }

    /**
     * Return the otherdata to be used by the mobile app.
     *
     * @return array
     */
    public function mobile_otherdata() {
        return [];
    }
}
