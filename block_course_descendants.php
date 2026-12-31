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
 * Main class
 *
 * @package     block_course_descendants
 * @author      Valery Fremaux <valery.fremaux@gmail.com>
 * @copyright   2013 Valery Fremaux (https://www.activeprolearn.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Commenting.ValidTags.Invalid
// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter

/**
 * Main block class.
 */
class block_course_descendants extends block_list {
    /**
     * Block initialization.
     */
    public function init() {
        $this->title = get_string('title', 'block_course_descendants');
    }

    /**
     * does the block have global settings.
     */
    public function has_config() {
        return false;
    }

    /**
     * does the block allow configurate it.
     */
    public function instance_allow_config() {
        return true;
    }

    /**
     * acceptable formats to add the block.
     */
    public function applicable_formats() {
        return ['all' => false, 'course' => true, 'site' => false];
    }

    /**
     * specialistion.
     */
    public function specialization() {
        if (!empty($this->config->blocktitle)) {
            $this->title = format_string($this->config->blocktitle);
        } else {
            $this->title = '';
        }
    }

    /**
     * Provide block content.
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     * @SuppressWarnings(PHPMD.NPathComplexity)
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     */
    public function get_content() {
        global $COURSE, $USER, $DB, $OUTPUT;

        if ($this->content !== null) {
            return $this->content;
        }

        $blockcontext = context_block::instance($this->instance->id);

        if (!enrol_is_enabled('meta')) {
            if (has_capability('block/course_descendants:configure', $blockcontext)) {
                $this->content = new stdClass();
                $this->content->items = [];
                $this->content->icons = [];
                $lbl = get_string('metasnotenabled', 'block_course_descendants');
                $this->content->footer = $OUTPUT->notification($lbl);
            } else {
                $this->content = new stdClass();
                $this->content->items = [];
                $this->content->icons = [];
                $this->content->footer = '';
                $this->title = '';
            }
        }

        // Fetch direct ascendants that are metas who point the current course as descendant.
        // Admin sees all descendants.
        $isadmin = has_capability('moodle/site:config', context_system::instance());
        $needcheckenrol = !empty($this->config->checkenrollment);

        if ($needcheckenrol && !$isadmin) {
            $sql = "
                 SELECT DISTINCT
                    c.id,
                    c.shortname,
                    c.fullname,
                    c.sortorder,
                    c.visible,
                    c.enddate,
                    c.summary,
                    c.summaryformat,
                    cc.name as catname,
                    cc.id as catid,
                    cc.visible as catvisible
                 FROM
                     {course} c,
                     {course_categories} cc,
                     {enrol} e,
                     {context} co,
                     {role_assignments} ra
                 WHERE
                    cc.id = c.category AND
                    e.customint1 = c.id AND
                    e.courseid = ? AND
                    e.enrol = 'meta' AND
                    co.instanceid = c.id AND
                    co.contextlevel = ".CONTEXT_COURSE." AND
                    ra.contextid = co.id AND
                    ra.userid = {$USER->id}
                 ORDER BY
                     cc.sortorder,
                     c.sortorder
            ";
        } else {
            $sql = "
                 SELECT DISTINCT
                    c.id,
                    c.shortname,
                    c.fullname,
                    c.sortorder,
                    c.visible,
                    c.summary,
                    c.enddate,
                    c.summaryformat,
                    cc.id as catid,
                    cc.name as catname,
                    cc.visible as catvisible
                 FROM
                     {course} c,
                     {course_categories} cc,
                     {enrol} e
                 WHERE
                    cc.id = c.category AND
                    e.courseid = ? AND
                    e.enrol = 'meta' AND
                    e.customint1 = c.id
                 ORDER BY
                     cc.sortorder,
                     c.sortorder
            ";
        }

        $descendants = $DB->get_records_sql($sql, [$COURSE->id]);

        $this->content = new stdClass();
        $this->content->items = [];
        $this->content->icons = [];
        $this->content->footer = '';

        if ($descendants) {
            $categorymem = '';
            foreach ($descendants as $descendant) {
                $catcontext = context_coursecat::instance($descendant->catid);
                if (
                    !$descendant->catvisible &&
                    !has_capability('moodle/category:viewhiddencategories', $catcontext)
                ) {
                    continue;
                }

                if ($categorymem != $descendant->catname) {
                    $categorymem = $descendant->catname;
                    $this->content->items[] = '<b>'.format_string($descendant->catname).'</b>';
                }

                // TODO : check visibility on course.
                $context = context_course::instance($descendant->id);
                $canseehidden = has_capability('moodle/course:viewhiddencourses', $context);
                $canedit = has_capability('moodle/course:manageactivities', $context);
                if (!$descendant->visible && !($canseehidden || $canedit)) {
                    continue;
                }

                // Check to see if past class, if so hide.
                if (
                    !empty($descendant->enddate) &&
                    ($descendant->enddate < time()) &&
                    !($canseehidden || $canedit)
                ) {
                    continue;
                }

                $icon  = '';
                $this->content->icons[] = $icon;

                if (!empty($this->config->stringlimit)) {
                    $fullname = shorten_text(format_string($descendant->fullname), $this->config->stringlimit ?? 0);
                } else {
                    $fullname = format_string($descendant->fullname);
                }

                $coursename = format_string($fullname);
                $courseurl = new moodle_url('/course/view.php', ['id' => $descendant->id]);
                $item = '<a title="'.$coursename.'" href="'.$courseurl.'">'.$coursename.'</a>';
                if (!empty($this->config->showdescription)) {
                    $description = format_text($descendant->summary);
                    $item .= '<div class="block-descendants course-description">'.$description.'</div>';
                }
                $this->content->items[] = $item;
            }
        } else {
            // If no descendants, make block invisible for everyone except when editing.
            $this->title = '';
        }

        return $this->content;
    }

    /**
     * Serialize and store config data
     * @param object $data
     * @param object $nolongerused imposed by parent implementation (core)
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
     */
    public function instance_config_save($data, $nolongerused = false) {
        if (!isset($data->showdescription)) {
            $data->showdescription = 0;
        }
        if (!isset($data->checkenrollment)) {
            $data->checkenrollment = 0;
        }

        parent::instance_config_save($data, false);
    }

    /**
     * Can user edit the block ?
     */
    public function user_can_edit() {
        global $COURSE;

        $context = context_course::instance($COURSE->id);

        if (has_capability('block/course_descendants:configure', $context)) {
            return true;
        }

        return false;
    }
}
