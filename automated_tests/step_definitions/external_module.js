//Add any of your own step definitions here
const { Given } = require('@badeball/cypress-cucumber-preprocessor')


/**
 * @module Versioning/MonitoringQR
 * @author Mintoo Xavier <min2xavier@gmail.com>
 * @example I should see the field labeled {string} disabled
 * @param {string} field_name - name of field
 * @description Verify field is disabled
 */
Given("I should see the field labeled {string} disabled", (field_name) => {
    let contains = ''
    let last_label = field_name
    field_name.split(' ').forEach((val) => {
        contains += `:has(:contains(${JSON.stringify(val)}))`
        last_label = val
    })
    let outer_element = `tr${contains}:has(input[type=text]):visible:first`

    cy.get(outer_element).within(() => {
        cy.get(`label:contains(${JSON.stringify(last_label)})`)
            .invoke('attr', 'id')
            .then(($id) => {
                let elm = cy.get('[name="' + $id.split('label-')[1] + '"]')
                elm.should('have.attr', 'disabled')
            })
    })
})


/**
 * @module Versioning
 * @author Mintoo Xavier <min2xavier@gmail.com>
 * @example I set the Versioning project setting "current-project-version" to "1.0 & draft" in the database for the current project
 * @param {string} key - the Versioning project setting key
 * @param {string} value - the value to store
 * @description Writes a Versioning project setting straight to redcap_external_module_settings for the
 * project in the current URL (pid=). Bypasses the module's validateSettings(), which only accepts numbers,
 * so a value containing HTML special characters can be used to check how piping escapes it.
 */
Given('I set the Versioning project setting {string} to {string} in the database for the current project', (key, value) => {
    const mysql = Cypress.env('mysql')
    const sqlString = (s) => "'" + s.replace(/\\/g, '\\\\').replace(/'/g, "\\'") + "'"

    cy.url().then((url) => {
        const pid = new URL(url).searchParams.get('pid')
        expect(pid, 'pid in the current URL').to.match(/^\d+$/)

        const sql = 'UPDATE redcap_external_module_settings s ' +
            'JOIN redcap_external_modules m ON m.external_module_id = s.external_module_id ' +
            `SET s.value = ${sqlString(value)} ` +
            `WHERE m.directory_prefix = 'versioning' AND s.project_id = ${pid} AND s.\`key\` = ${sqlString(key)}; ` +
            'SELECT s.value FROM redcap_external_module_settings s ' +
            'JOIN redcap_external_modules m ON m.external_module_id = s.external_module_id ' +
            `WHERE m.directory_prefix = 'versioning' AND s.project_id = ${pid} AND s.\`key\` = ${sqlString(key)};`

        // cy.exec has no stdin option: pipe the SQL in base64-encoded so the shell never
        // interprets it (the value may contain & ; ' etc.). docker_bin/mysql uses `docker exec -i`.
        cy.exec(`echo ${btoa(sql)} | base64 -d | ${mysql.path} -N -u${mysql.db_user} -p${mysql.db_pass} ${mysql.db_name}`)
            .its('stdout')
            .should('contain', value)
    })
})
