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

namespace mod_questionnaire;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * The questionnaire settings form.
 * @package mod_questionnaire
 * @copyright  2016 Mike Churchward (mike.churchward@poetgroup.org)
 * @author     Mike Churchward
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class settings_form extends \moodleform {
    /**
     * Defines the form.
     *
     * Expects $customdata['questionnaire'] to hold the questionnaire being edited.
     */
    public function definition() {
        $questionnaire = $this->_customdata['questionnaire'];

        $mform    =& $this->_form;

        $mform->addElement('header', 'contenthdr', get_string('contentoptions', 'questionnaire'));

        $realms = \mod_questionnaire\form_options::realm();
        if (!$questionnaire->capabilities()->can_create_templates()) {
            unset($realms['template']);
        }
        if (!$questionnaire->capabilities()->can_create_public()) {
            unset($realms['public']);
        }
        if (isset($realms['public']) || isset($realms['template'])) {
            $mform->addElement('select', 'realm', get_string('realm', 'questionnaire'), $realms);
            $mform->setDefault('realm', $questionnaire->survey()->realm());
            $mform->addHelpButton('realm', 'realm', 'questionnaire');
            // A public questionnaire that others use stays public; the controller enforces this too.
            if ($questionnaire->public_realm_locked()) {
                $mform->hardFreeze('realm');
                $mform->addElement('static', 'realmlocked', '', get_string('realmlocked', 'questionnaire'));
            }
        } else {
            $mform->addElement('hidden', 'realm', 'private');
        }
        $mform->setType('realm', PARAM_ALPHA);

        $mform->addElement('text', 'title', get_string('title', 'questionnaire'), ['size' => '60']);
        $mform->setDefault('title', $questionnaire->surveytitle());
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', null, 'required', null, 'client');
        $mform->addHelpButton('title', 'title', 'questionnaire');

        $mform->addElement('text', 'subtitle', get_string('subtitle', 'questionnaire'), ['size' => '60']);
        $mform->setDefault('subtitle', $questionnaire->surveysubtitle());
        $mform->setType('subtitle', PARAM_TEXT);
        $mform->addHelpButton('subtitle', 'subtitle', 'questionnaire');

        $editoroptions = ['maxfiles' => EDITOR_UNLIMITED_FILES, 'trusttext' => true];
        $mform->addElement('editor', 'info', get_string('additionalinfo', 'questionnaire'), null, $editoroptions);
        $mform->setDefault('info', $questionnaire->surveyinfo());
        $mform->setType('info', PARAM_RAW);
        $mform->addHelpButton('info', 'additionalinfo', 'questionnaire');

        $mform->addElement('header', 'submithdr', get_string('submitoptions', 'questionnaire'));

        $mform->addElement('text', 'thankspage', get_string('url', 'questionnaire'), ['size' => '60']);
        // Validated as a URL in validation(), so a bad URL is reported rather than silently dropped.
        $mform->setType('thankspage', PARAM_RAW_TRIMMED);
        $mform->setDefault('thankspage', $questionnaire->survey()->thankspage());
        $mform->addHelpButton('thankspage', 'url', 'questionnaire');

        $mform->addElement('static', 'confmes', get_string('confalts', 'questionnaire'));
        $mform->addHelpButton('confmes', 'confpage', 'questionnaire');

        $mform->addElement('text', 'thankhead', get_string('headingtext', 'questionnaire'), ['size' => '30']);
        $mform->setType('thankhead', PARAM_TEXT);
        $mform->setDefault('thankhead', $questionnaire->survey()->thankhead());

        $editoroptions = ['maxfiles' => EDITOR_UNLIMITED_FILES, 'trusttext' => true];
        $mform->addElement('editor', 'thankbody', get_string('bodytext', 'questionnaire'), null, $editoroptions);
        $mform->setType('thankbody', PARAM_RAW);
        $mform->setDefault('thankbody', $questionnaire->survey()->thankbody());

        $allowemailreporting = get_config('questionnaire', 'allowemailreporting');
        if (!$allowemailreporting) {
            $attributes = ['size' => '75', 'disabled' => 'disabled'];
        } else {
            $attributes = ['size' => '75'];
        }
        $mform->addElement('text', 'email', get_string('email', 'questionnaire'), $attributes);
        $mform->setType('email', PARAM_TEXT);
        $mform->setDefault('email', $questionnaire->survey()->email());
        $mform->addHelpButton('email', 'sendemail', 'questionnaire');

        // Hidden fields.
        $mform->addElement('hidden', 'id', 0);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'sid', 0);
        $mform->setType('sid', PARAM_INT);

        // Buttons.

        $submitlabel = get_string('savechangesanddisplay');
        $submit2label = get_string('savechangesandreturntocourse');
        $mform = $this->_form;

        // Elements in a row need a group.
        $buttonarray = [];
        $buttonarray[] = &$mform->createElement('submit', 'submitbutton2', $submit2label);
        $buttonarray[] = &$mform->createElement('submit', 'submitbutton', $submitlabel);
        $buttonarray[] = &$mform->createElement('cancel');

        $mform->addGroup($buttonarray, 'buttonar', '', [' '], false);
        $mform->setType('buttonar', PARAM_RAW);
        $mform->closeHeaderBefore('buttonar');
    }

    /**
     * Validation rules for form.
     * @param array $data array of ("fieldname"=>value) of submitted data
     * @param array $files array of uploaded files "element_name"=>tmp_file_path
     * @return array of "element_name"=>"error_description" if there are errors,
     *         or an empty array if everything is OK (true allowed for backwards compatibility too).
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $thankspage = trim($data['thankspage'] ?? '');
        if ($thankspage !== '' && clean_param($thankspage, PARAM_URL) !== $thankspage) {
            $errors['thankspage'] = get_string('invalidurl', 'error');
        }
        return $errors;
    }
}
