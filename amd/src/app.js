// This file is part of Moodle - http://moodle.org/.

/**
 * Main AMD entry point for local_student_export.
 *
 * @module     local_student_export/app
 * @copyright  2026 Your Organisation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define([
    'core/ajax',
    'core/templates',
    'core/notification'
], function(Ajax, Templates, Notification) {
    'use strict';

    const SELECTORS = {
        app: '[data-region="student-export-app"]',
        content: '[data-region="student-export-content"]',
        userSearch: '[data-action="student-search"]',
        searchResults: '[data-region="student-search-results"]'
    };

    // eslint-disable-next-line no-unused-vars
    let searchTimer = null;

   let userSearchTimer = null;

const userSearchState = {
    query: '',
    page: 0,
    perpage: 10
};

const flowState = {
    userid: null,
    studentName: '',
    courseid: null,
    courseName: '',
    category: ''
};

/**
 * Search users through Moodle AJAX.
 *
 * @param {String} query Search query.
 * @param {Number} page Page number.
 * @returns {Promise<Object>}
 */
const searchUsers = async(query = '', page = 0) => {
    const requests = Ajax.call([{
        methodname: 'local_student_export_search_users',
        args: {
            query: query,
            page: page,
            perpage: userSearchState.perpage
        }
    }]);

    return requests[0];
};

    /**
     * Get enrolled courses for a user.
     *
     * @param {Number} userid User ID.
     * @returns {Promise<Array>}
     */
    const getUserCourses = async(userid) => {
        const requests = Ajax.call([{
            methodname: 'local_student_export_get_user_courses',
            args: {
                userid: parseInt(userid, 10)
            }
        }]);

        return requests[0];
    };
    /**
     * Get completed activities for a user/course/category.
     *
     * @param {Number} userid User ID.
     * @param {Number} courseid Course ID.
     * @param {String} category Evidence category.
     * @returns {Promise<Array>}
     */
const getCompletedActivities = async(userid, courseid, category) => {
    const requests = Ajax.call([{
        methodname: 'local_student_export_get_completed_activities',
        args: {
            userid: parseInt(userid, 10),
            courseid: parseInt(courseid, 10),
            category: category
        }
    }]);

    return requests[0];
};

    /**
     * Render the initial student selector.
     *
     * @returns {Promise<void>}
     */
    const renderInitialView = async() => {
        const content = document.querySelector(SELECTORS.content);

        if (!content) {
            return;
        }

        const context = {
            title: 'Step 1: Select a student',
            description: 'Search for a student to begin collecting assessment evidence.'
        };

        const html = await Templates.render(
            'local_student_export/user_selector',
            context
        );

        Templates.replaceNodeContents(content, html, '');
    };

    /**
     * Escape HTML before injecting user-provided values.
     *
     * @param {String} value Raw value.
     * @returns {String}
     */
    const escapeHtml = (value) => {
        const div = document.createElement('div');
        div.textContent = value || '';
        return div.innerHTML;
    };
    /**
     * Render dashboard navigation bar.
     *
     * @param {String} step Current step.
     * @returns {String}
     */
const renderFlowNav = (step) => {
    const steps = {
        users: 'Students',
        courses: 'Courses',
        categories: 'Categories',
        activities: 'Activities'
    };

    const order = ['users', 'courses', 'categories', 'activities'];
    const currentIndex = order.indexOf(step);

    const crumbs = order.map((key, index) => {
        const active = key === step ? 'is-active' : '';
        const available = index <= currentIndex ? 'is-available' : '';

        return `
            <span class="local-student-export-crumb ${active} ${available}">
                ${steps[key]}
            </span>
        `;
    }).join('<span class="local-student-export-crumb-separator">›</span>');

    const backButton = step === 'users' ? '' : `
        <button type="button"
                class="btn btn-secondary btn-sm"
                data-action="flow-back"
                data-current-step="${step}">
            ← Back
        </button>
    `;

    const resetButton = step === 'users' ? '' : `
        <button type="button"
                class="btn btn-link btn-sm"
                data-action="flow-reset">
            Start over
        </button>
    `;

    return `
        <div class="local-student-export-flow-nav">
            <div class="local-student-export-crumbs">
                ${crumbs}
            </div>
            <div class="local-student-export-flow-actions">
                ${backButton}
                ${resetButton}
            </div>
        </div>
    `;
};
    /**
     * Render user search results.
     *
     * @param {HTMLElement} target Results region.
     * @param {Object} response User search response.
     */
const renderUserResults = (target, response) => {
    const users = response.users || [];

    if (!users.length) {
        target.innerHTML = '<div class="alert alert-warning mb-0">No matching users found.</div>';
        return;
    }

    const start = (response.page * response.perpage) + 1;
    const end = start + users.length - 1;

    const items = users.map((user) => {
        return `
            <button
                type="button"
                class="list-group-item list-group-item-action"
                data-action="select-user"
                data-user-id="${user.id}"
                data-user-name="${escapeHtml(user.fullname)}"
            >
                <span class="lse-item-main">
                    <strong>${escapeHtml(user.fullname)}</strong>
                </span>
                <span class="lse-item-meta text-muted">
                    ${escapeHtml(user.email)} · ${escapeHtml(user.username)}
                </span>
            </button>
        `;
    }).join('');

    const previousDisabled = response.hasprevious ? '' : 'disabled';
    const nextDisabled = response.hasnext ? '' : 'disabled';

    target.innerHTML = `
    ${renderFlowNav('users')}
    <div class="d-flex justify-content-between align-items-center mb-2">
            <div class="text-muted">
                Showing ${start}-${end} of ${response.total} students
            </div>
            <div class="text-muted">
                Page ${response.page + 1}
            </div>
        </div>

        <div class="list-group mb-3">
            ${items}
        </div>

        <div class="d-flex justify-content-between align-items-center">
            <button
                type="button"
                class="btn btn-secondary btn-sm"
                data-action="user-page"
                data-page="${response.previouspage}"
                ${previousDisabled}
            >
                ◀ Previous
            </button>

            <button
                type="button"
                class="btn btn-secondary btn-sm"
                data-action="user-page"
                data-page="${response.nextpage}"
                ${nextDisabled}
            >
                Next ▶
            </button>
        </div>
    `;
};
/**
 * Load and render a user page.
 *
 * @param {String} query Search query.
 * @param {Number} page Page number.
 */
const loadUserPage = async(query = '', page = 0) => {
    const root = document.querySelector(SELECTORS.app);
    const resultsRegion = root.querySelector(SELECTORS.searchResults);

    userSearchState.query = query;
    userSearchState.page = page;

    resultsRegion.innerHTML = '<div class="text-muted">Loading students...</div>';

    try {
        const response = await searchUsers(query, page);
        renderUserResults(resultsRegion, response);
    } catch (error) {
        Notification.exception(error);
    }
};

    /**
     * Render enrolled courses.
     *
     * @param {HTMLElement} target Target region.
     * @param {Array} courses Course records.
     * @param {String} studentName Selected student name.
     * @param {*} userid
     */
const renderCourseResults = (target, courses, studentName, userid) => {
    if (!courses.length) {
       target.innerHTML =
    renderFlowNav('activities') +
    '<div class="alert alert-warning mb-0">' +
                'Selected student: <strong>' + escapeHtml(studentName) + '</strong><br>' +
                'No enrolled courses found for this student.' +
            '</div>';
        return;
    }

    const items = courses.map((course) => {
        return `
            <button
                type="button"
                class="list-group-item list-group-item-action"
                data-action="select-course"
                data-user-id="${escapeHtml(userid)}"
                data-student-name="${escapeHtml(studentName)}"
                data-course-id="${course.id}"
                data-course-name="${escapeHtml(course.fullname)}"
            >
                <span class="lse-item-main">
                    <strong>${escapeHtml(course.fullname)}</strong>
                </span>
                <span class="lse-item-meta text-muted">
                    ${escapeHtml(course.shortname)}
                </span>
            </button>
        `;
    }).join('');

   target.innerHTML =
    renderFlowNav('courses') +
    '<div class="mb-3">' +
            '<div class="alert alert-success">' +
                'Selected student: <strong>' + escapeHtml(studentName) + '</strong>' +
            '</div>' +
            '<h3 class="h5">Step 2: Select a course</h3>' +
            '<p class="text-muted">Choose one of the student’s enrolled courses.</p>' +
        '</div>' +
        '<div class="list-group">' + items + '</div>';
};
/**
 * Render evidence categories for a selected course.
 *
 * @param {HTMLElement} target Target region.
 * @param {String} studentName Selected student name.
 * @param {String} courseName Selected course name.
 * @param {Number} userid Selected user ID.
 * @param {Number} courseid Selected course ID.
 */
const renderCategoryResults = (target, studentName, courseName, userid, courseid) => {
    const downloadAllUrl =
        M.cfg.wwwroot +
        '/local/student_export/export_all.php' +
        '?userid=' + encodeURIComponent(userid) +
        '&courseid=' + encodeURIComponent(courseid) +
        '&sesskey=' + encodeURIComponent(M.cfg.sesskey);

    target.innerHTML =
        renderFlowNav('categories') +
        '<div class="mb-3">' +
            '<div class="alert alert-success">' +
                'Selected student: <strong>' + escapeHtml(studentName) + '</strong><br>' +
                'Selected course: <strong>' + escapeHtml(courseName) + '</strong>' +
            '</div>' +
            '<h3 class="h5">Step 3: Select evidence category</h3>' +
            '<p class="text-muted">Choose the type of assessment evidence to view.</p>' +
        '</div>' +

        '<div class="list-group mb-3">' +
            '<button type="button" class="list-group-item list-group-item-action" ' +
                'data-action="select-category" ' +
                'data-category="quiz" ' +
                'data-user-id="' + userid + '" ' +
                'data-course-id="' + courseid + '" ' +
                'data-student-name="' + escapeHtml(studentName) + '" ' +
                'data-course-name="' + escapeHtml(courseName) + '">' +
                '<strong>Quizzes</strong><br>' +
                '<small class="text-muted">Export completed quiz attempts as branded PDFs.</small>' +
            '</button>' +

            '<button type="button" class="list-group-item list-group-item-action" ' +
                'data-action="select-category" ' +
                'data-category="assign" ' +
                'data-user-id="' + userid + '" ' +
                'data-course-id="' + courseid + '" ' +
                'data-student-name="' + escapeHtml(studentName) + '" ' +
                'data-course-name="' + escapeHtml(courseName) + '">' +
                '<strong>Assignments</strong><br>' +
                '<small class="text-muted">Export uploaded files and a compliance cover sheet as a ZIP.</small>' +
            '</button>' +

            '<button type="button" class="list-group-item list-group-item-action" ' +
                'data-action="select-category" ' +
                'data-category="knowledgecheck" ' +
                'data-user-id="' + userid + '" ' +
                'data-course-id="' + courseid + '" ' +
                'data-student-name="' + escapeHtml(studentName) + '" ' +
                'data-course-name="' + escapeHtml(courseName) + '">' +
                '<strong>Knowledge Checks</strong><br>' +
                '<small class="text-muted">Export completed knowledge check attempts as branded PDFs.</small>' +
            '</button>' +
        '</div>' +

        '<div class="text-center mt-3">' +
            '<a class="btn btn-primary px-4" href="' + downloadAllUrl + '">' +
                'Download All Evidence' +
            '</a>' +
        '</div>';
};

/**
 * Render completed activities.
 *
 * @param {HTMLElement} target Target region.
 * @param {Array} activities Activity records.
 * @param {String} studentName Selected student name.
 * @param {String} courseName Selected course name.
 * @param {String} category Selected category.
 * @param {Number} userid User ID.
 * @param {Number} courseid Course ID.
 */
const renderActivityResults = (target, activities, studentName, courseName, category, userid, courseid) => {
    const categoryLabels = {
        quiz: 'Quizzes',
        assign: 'Assignments',
        knowledgecheck: 'Knowledge Checks'
    };

    if (!activities.length) {
        target.innerHTML =
            '<div class="alert alert-warning mb-0">' +
                'Selected student: <strong>' + escapeHtml(studentName) + '</strong><br>' +
                'Selected course: <strong>' + escapeHtml(courseName) + '</strong><br>' +
                'Selected category: <strong>' + escapeHtml(categoryLabels[category] || category) + '</strong><br><br>' +
                'No completed activities found for this category.' +
            '</div>';
        return;
    }

    const rows = activities.map((activity) => {
        const baseExportUrl = M.cfg.wwwroot +
        '/local/student_export/export.php' +
        '?userid=' + encodeURIComponent(userid) +
        '&courseid=' + encodeURIComponent(courseid) +
        '&cmid=' + encodeURIComponent(activity.cmid) +
        '&type=' + encodeURIComponent(activity.type) +
        '&sesskey=' + encodeURIComponent(M.cfg.sesskey);

    const viewUrl = baseExportUrl + '&mode=view';
    const downloadUrl = baseExportUrl + '&mode=download';

    let evidenceButtons = '';

    if (activity.type === 'quiz' || activity.type === 'knowledgecheck') {
        evidenceButtons = `
            <a class="btn btn-secondary btn-sm mr-1"
            href="${viewUrl}"
            target="_blank"
            rel="noopener">
                View PDF
            </a>

            <a class="btn btn-primary btn-sm"
            href="${downloadUrl}">
                Download
            </a>
        `;
    } else {
        evidenceButtons = `
            <a class="btn btn-primary btn-sm"
            href="${downloadUrl}">
                Download Evidence
            </a>
        `;
    }

        return `
            <tr>
                <td>
                    <div class="lse-item-main">
                        <strong>${escapeHtml(activity.name)}</strong>
                    </div>
                    <div class="lse-item-meta text-muted">
                        ${escapeHtml(activity.type)}
                    </div>
                </td>
                <td>${escapeHtml(activity.status)}</td>
                <td>${escapeHtml(activity.completedtimestr)}</td>
                <td>${escapeHtml(activity.grade || '-')}</td>
                <td>${escapeHtml(String(activity.attemptcount))}</td>
                <td class="text-right">
                    ${evidenceButtons}
                </td>
            </tr>
        `;
    }).join('');

   target.innerHTML =
    renderFlowNav('activities') +
    '<div class="mb-3">' +
            '<div class="alert alert-success">' +
                'Selected student: <strong>' + escapeHtml(studentName) + '</strong><br>' +
                'Selected course: <strong>' + escapeHtml(courseName) + '</strong><br>' +
                'Selected category: <strong>' + escapeHtml(categoryLabels[category] || category) + '</strong>' +
            '</div>' +
            '<h3 class="h5">Step 4: Completed activities</h3>' +
            '<p class="text-muted">Download the available evidence for each completed activity.</p>' +
        '</div>' +
        '<div class="table-responsive">' +
            '<table class="table table-striped table-hover">' +
                '<thead>' +
                    '<tr>' +
                        '<th>Activity</th>' +
                        '<th>Status</th>' +
                        '<th>Completed</th>' +
                        '<th>Grade</th>' +
                        '<th>Attempts</th>' +
                        '<th class="text-right">Evidence</th>' +
                    '</tr>' +
                '</thead>' +
                '<tbody>' + rows + '</tbody>' +
            '</table>' +
        '</div>';
};

/**
 * Handle user search input.
 *
 * @param {HTMLElement} input Search input.
 */
const handleUserSearch = (input) => {
    const query = input.value.trim();

    window.clearTimeout(userSearchTimer);

    userSearchTimer = window.setTimeout(() => {
        loadUserPage(query, 0);
    }, 300);
};

    /**
     * Register page events.
     */
    const registerEvents = () => {
        const root = document.querySelector(SELECTORS.app);

        if (!root) {
            return;
        }

        root.addEventListener('input', function(event) {
            if (event.target.matches(SELECTORS.userSearch)) {
                handleUserSearch(event.target);
            }
        });

        root.addEventListener('click', async function(event) {
            const resetButton = event.target.closest('[data-action="flow-reset"]');

if (resetButton) {
    flowState.userid = null;
    flowState.studentName = '';
    flowState.courseid = null;
    flowState.courseName = '';
    flowState.category = '';

    await renderInitialView();
    registerEvents();
    await loadUserPage(userSearchState.query || '', userSearchState.page || 0);
    return;
}

const backButton = event.target.closest('[data-action="flow-back"]');

if (backButton) {
    const currentStep = backButton.getAttribute('data-current-step');
    const resultsRegion = root.querySelector(SELECTORS.searchResults);

    if (currentStep === 'courses') {
        await loadUserPage(userSearchState.query || '', userSearchState.page || 0);
        return;
    }

    if (currentStep === 'categories') {
        resultsRegion.innerHTML =
            '<div class="text-muted">Loading enrolled courses...</div>';

        try {
            const courses = await getUserCourses(flowState.userid);
            renderCourseResults(resultsRegion, courses, flowState.studentName, flowState.userid);
        } catch (error) {
            Notification.exception(error);
        }

        return;
    }

    if (currentStep === 'activities') {
        renderCategoryResults(
            resultsRegion,
            flowState.studentName,
            flowState.courseName,
            flowState.userid,
            flowState.courseid
        );
        return;
    }
}
            const pageButton = event.target.closest('[data-action="user-page"]');
            if (pageButton) {
                const page = parseInt(pageButton.getAttribute('data-page'), 10);
                await loadUserPage(userSearchState.query, page);
                return;
            }
    const userButton = event.target.closest('[data-action="select-user"]');

    if (userButton) {
        const userid = userButton.getAttribute('data-user-id');
        const username = userButton.getAttribute('data-user-name');
        flowState.userid = userid;
        flowState.studentName = username;
        flowState.courseid = null;
        flowState.courseName = '';
        flowState.category = '';
        const resultsRegion = root.querySelector(SELECTORS.searchResults);

        resultsRegion.innerHTML =
            '<div class="text-muted">Loading enrolled courses for ' + escapeHtml(username) + '...</div>';

        try {
            const courses = await getUserCourses(userid);
            renderCourseResults(resultsRegion, courses, username, userid);
        } catch (error) {
            Notification.exception(error);
        }

        return;
    }

    const courseButton = event.target.closest('[data-action="select-course"]');

    if (courseButton) {
        const userid = courseButton.getAttribute('data-user-id');
        const studentName = courseButton.getAttribute('data-student-name');
        const courseid = courseButton.getAttribute('data-course-id');
        const courseName = courseButton.getAttribute('data-course-name');
        flowState.userid = userid;
        flowState.studentName = studentName;
        flowState.courseid = courseid;
        flowState.courseName = courseName;
        flowState.category = '';
        const resultsRegion = root.querySelector(SELECTORS.searchResults);

        renderCategoryResults(
            resultsRegion,
            studentName,
            courseName,
            userid,
            courseid
        );

        return;
    }

    const categoryButton = event.target.closest('[data-action="select-category"]');

if (categoryButton) {
    const category = categoryButton.getAttribute('data-category');
    flowState.category = category;
    const userid = categoryButton.getAttribute('data-user-id');
    const courseid = categoryButton.getAttribute('data-course-id');
    const studentName = categoryButton.getAttribute('data-student-name');
    const courseName = categoryButton.getAttribute('data-course-name');

    const resultsRegion = root.querySelector(SELECTORS.searchResults);

    resultsRegion.innerHTML =
        '<div class="text-muted">Loading completed activities...</div>';

    try {
        const activities = await getCompletedActivities(userid, courseid, category);

        renderActivityResults(
            resultsRegion,
            activities,
            studentName,
            courseName,
            category,
            userid,
            courseid
        );
    } catch (error) {
        Notification.exception(error);
    }

    return;
}
});
    };


    /**
     * Initialise the module.
     */
    const init = async() => {
        try {
            await renderInitialView();
            registerEvents();
            await loadUserPage('', 0);
        } catch (error) {
            Notification.exception(error);
        }
    };

    return {
        init: init
    };
});