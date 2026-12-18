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
 * Student evidence export: select a student, a course and a category, then download evidence.
 *
 * All markup comes from Mustache templates in local_student_export/templates.
 *
 * @module     local_student_export/app
 * @copyright  2026 LMS Labs (LMS Hosting Services)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Templates from 'core/templates';
import Notification from 'core/notification';
import {get_strings as getStrings} from 'core/str';
import Config from 'core/config';

const SELECTORS = {
    app: '[data-region="student-export-app"]',
    content: '[data-region="student-export-content"]',
    userSearch: '[data-action="student-search"]',
    searchResults: '[data-region="student-search-results"]',
};

const STEPS = ['users', 'courses', 'categories', 'activities'];

const userSearchState = {
    query: '',
    page: 0,
    perpage: 10,
};

const flowState = {
    userid: null,
    studentName: '',
    courseid: null,
    courseName: '',
    category: '',
};

/** @type {Object} Labels loaded once from the language pack. */
let labels = {};

let userSearchTimer = null;

/**
 * Load the labels the module builds contexts with.
 *
 * @returns {Promise<void>}
 */
const loadLabels = async() => {
    const keys = ['stepstudents', 'stepcourses', 'stepcategories', 'stepactivities',
        'quizzes', 'assignments', 'knowledgechecks', 'typequiz', 'typeassign', 'typeknowledgecheck'];
    const values = await getStrings(keys.map((key) => ({key, component: 'local_student_export'})));
    labels = {};
    keys.forEach((key, index) => {
        labels[key] = values[index];
    });
};

/**
 * Call one web service function.
 *
 * @param {String} methodname Function name.
 * @param {Object} args Arguments.
 * @returns {Promise}
 */
const callService = (methodname, args) => Ajax.call([{methodname, args}])[0];

/**
 * Context for the step navigation.
 *
 * @param {String} step Current step.
 * @returns {Object}
 */
const flowNavContext = (step) => {
    const stepLabels = {
        users: labels.stepstudents,
        courses: labels.stepcourses,
        categories: labels.stepcategories,
        activities: labels.stepactivities,
    };
    const currentIndex = STEPS.indexOf(step);

    return {
        step,
        showactions: step !== 'users',
        crumbs: STEPS.map((key, index) => ({
            label: stepLabels[key],
            active: key === step,
            available: index <= currentIndex,
            separator: index > 0,
        })),
    };
};

/**
 * Render a template into a region.
 *
 * @param {HTMLElement} target Region.
 * @param {String} template Template name.
 * @param {Object} context Template context.
 * @returns {Promise<void>}
 */
const renderInto = async(target, template, context) => {
    const {html, js} = await Templates.renderForPromise(template, context);
    Templates.replaceNodeContents(target, html, js);
};

/**
 * Results region of the app.
 *
 * @returns {HTMLElement|null}
 */
const resultsRegion = () => document.querySelector(SELECTORS.app)?.querySelector(SELECTORS.searchResults) ?? null;

/**
 * Render the student selector.
 *
 * @returns {Promise<void>}
 */
const renderInitialView = async() => {
    const content = document.querySelector(SELECTORS.content);
    if (content) {
        await renderInto(content, 'local_student_export/user_selector', {});
    }
};

/**
 * Load and render one page of students.
 *
 * @param {String} query Search query.
 * @param {Number} page Page number.
 * @returns {Promise<void>}
 */
const loadUserPage = async(query = '', page = 0) => {
    const target = resultsRegion();
    if (!target) {
        return;
    }

    userSearchState.query = query;
    userSearchState.page = page;

    await renderInto(target, 'local_student_export/loading', {});

    const response = await callService('local_student_export_search_users', {
        query,
        page,
        perpage: userSearchState.perpage,
    });

    const users = response.users || [];
    const from = (response.page * response.perpage) + 1;

    await renderInto(target, 'local_student_export/user_results', {
        flownav: flowNavContext('users'),
        hasusers: users.length > 0,
        users,
        range: {from, to: from + users.length - 1, total: response.total},
        pagenumber: response.page + 1,
        hasprevious: response.hasprevious,
        previouspage: response.previouspage,
        hasnext: response.hasnext,
        nextpage: response.nextpage,
    });
};

/**
 * Load and render the selected student's courses.
 *
 * @returns {Promise<void>}
 */
const loadCourses = async() => {
    const target = resultsRegion();
    await renderInto(target, 'local_student_export/loading', {courses: true, studentname: flowState.studentName});

    const courses = await callService('local_student_export_get_user_courses', {
        userid: parseInt(flowState.userid, 10),
    });

    await renderInto(target, 'local_student_export/course_results', {
        flownav: flowNavContext('courses'),
        studentname: flowState.studentName,
        userid: flowState.userid,
        hascourses: courses.length > 0,
        courses,
    });
};

/**
 * Render the evidence categories for the selected course.
 *
 * @returns {Promise<void>}
 */
const showCategories = async() => {
    const url = new URL(Config.wwwroot + '/local/student_export/export_all.php');
    url.searchParams.set('userid', flowState.userid);
    url.searchParams.set('courseid', flowState.courseid);
    url.searchParams.set('sesskey', Config.sesskey);

    await renderInto(resultsRegion(), 'local_student_export/category_results', {
        flownav: flowNavContext('categories'),
        studentname: flowState.studentName,
        coursename: flowState.courseName,
        userid: flowState.userid,
        courseid: flowState.courseid,
        downloadallurl: url.toString(),
    });
};

/**
 * Build the export link for one activity.
 *
 * @param {Object} activity Activity record.
 * @param {String} mode view or download.
 * @returns {String}
 */
const exportUrl = (activity, mode) => {
    const url = new URL(Config.wwwroot + '/local/student_export/export.php');
    url.searchParams.set('userid', flowState.userid);
    url.searchParams.set('courseid', flowState.courseid);
    url.searchParams.set('cmid', activity.cmid);
    url.searchParams.set('type', activity.type);
    url.searchParams.set('sesskey', Config.sesskey);
    url.searchParams.set('mode', mode);
    return url.toString();
};

/**
 * Load and render the completed activities of a category.
 *
 * @returns {Promise<void>}
 */
const loadActivities = async() => {
    const target = resultsRegion();
    const category = flowState.category;
    const categoryLabels = {quiz: labels.quizzes, assign: labels.assignments, knowledgecheck: labels.knowledgechecks};
    const typeLabels = {quiz: labels.typequiz, assign: labels.typeassign, knowledgecheck: labels.typeknowledgecheck};

    await renderInto(target, 'local_student_export/loading', {activities: true});

    const activities = await callService('local_student_export_get_completed_activities', {
        userid: parseInt(flowState.userid, 10),
        courseid: parseInt(flowState.courseid, 10),
        category,
    });

    await renderInto(target, 'local_student_export/activity_results', {
        flownav: flowNavContext('activities'),
        studentname: flowState.studentName,
        coursename: flowState.courseName,
        categorylabel: categoryLabels[category] || category,
        hasactivities: activities.length > 0,
        activities: activities.map((activity) => ({
            ...activity,
            typelabel: typeLabels[activity.type] || activity.type,
            ispdf: activity.type === 'quiz' || activity.type === 'knowledgecheck',
            viewurl: exportUrl(activity, 'view'),
            downloadurl: exportUrl(activity, 'download'),
        })),
    });
};

/**
 * Go back one step.
 *
 * @param {String} currentStep Step being left.
 * @returns {Promise<void>}
 */
const goBack = async(currentStep) => {
    if (currentStep === 'courses') {
        await loadUserPage(userSearchState.query, userSearchState.page);
    } else if (currentStep === 'categories') {
        await loadCourses();
    } else if (currentStep === 'activities') {
        await showCategories();
    }
};

/**
 * Start again from the student search.
 *
 * @returns {Promise<void>}
 */
const reset = async() => {
    Object.assign(flowState, {userid: null, studentName: '', courseid: null, courseName: '', category: ''});
    await renderInitialView();
    await loadUserPage(userSearchState.query, userSearchState.page);
};

/**
 * Handle a click inside the app.
 *
 * @param {Event} event Click event.
 * @returns {Promise<void>}
 */
const handleClick = async(event) => {
    const button = event.target.closest('[data-action]');
    if (!button) {
        return;
    }

    switch (button.dataset.action) {
        case 'flow-reset':
            await reset();
            break;
        case 'flow-back':
            await goBack(button.dataset.currentStep);
            break;
        case 'user-page':
            await loadUserPage(userSearchState.query, parseInt(button.dataset.page, 10));
            break;
        case 'select-user':
            Object.assign(flowState, {
                userid: button.dataset.userId,
                studentName: button.dataset.userName,
                courseid: null,
                courseName: '',
                category: '',
            });
            await loadCourses();
            break;
        case 'select-course':
            Object.assign(flowState, {
                courseid: button.dataset.courseId,
                courseName: button.dataset.courseName,
                category: '',
            });
            await showCategories();
            break;
        case 'select-category':
            flowState.category = button.dataset.category;
            await loadActivities();
            break;
    }
};

/**
 * Register page events once on the app root.
 */
const registerEvents = () => {
    const root = document.querySelector(SELECTORS.app);
    if (!root) {
        return;
    }

    root.addEventListener('input', (event) => {
        if (!event.target.matches(SELECTORS.userSearch)) {
            return;
        }
        const query = event.target.value.trim();
        window.clearTimeout(userSearchTimer);
        userSearchTimer = window.setTimeout(() => {
            loadUserPage(query, 0).catch(Notification.exception);
        }, 300);
    });

    root.addEventListener('click', (event) => {
        handleClick(event).catch(Notification.exception);
    });
};

/**
 * Initialise the module.
 */
export const init = () => {
    registerEvents();
    loadLabels()
        .then(renderInitialView)
        .then(() => loadUserPage('', 0))
        .catch(Notification.exception);
};
