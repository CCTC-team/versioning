Feature: E.122.1400 - The system shall support the ability to pipe the current CRF version of the Versioning external module into field labels, @DEFAULT, alerts and PDFs.

  As a REDCap end user
  I want the [em-project-setting-value:versioning:current-project-version] smart variable to show the current CRF version wherever piping works
  So that forms, alerts and PDFs carry the version without a core code patch

  # Needs REDCap with the em-project-setting-value smart variable (core change + EM Framework PR #884).

  Scenario: Enable external Module from Control Center
    Given I login to REDCap with the user "Test_Admin"
    When I click on the link labeled "Control Center"
    # EMAIL ADDRESS SET FOR REDCAP ADMIN - without it, emails are not send out from system
    When I click on the link labeled "General Configuration"
    Then I should see "General Configuration"
    When I enter "redcap@test.instance" into the input field labeled "Email Address of REDCap Administrator"
    And I click on the button labeled "Save Changes"
    Then I should see "Your system configuration values have now been changed"

    Given I click on the link labeled "Manage"
    Then I should see "External Modules - Module Manager"
    And I click on the button labeled "Disable"
    Then I should see "Disable module?"
    When I click on the button labeled "Disable module"
    Then I should NOT see "Versioning - v1.2.0"
    When I click on the button labeled "Enable a module"
    And I wait for 2 seconds
    Then I should see "Available Modules"
    And I click on the button labeled "Enable" in the row labeled "Versioning"
    And I wait for 1 second
    And I click on the button labeled "Enable"
    Then I should see "Versioning - v1.2.0"

  Scenario: Numeric value pipes into the label, @DEFAULT, alert subject + body and PDF
    # Explicit start page: with the record-PDF steps below, this scenario began on a blank page
    # (about:blank) in 3 of 3 runs. Cause not found; the same file with blank-PDF steps did not.
    Given I login to REDCap with the user "Test_Admin"
    And I create a new project named "E.122.1400" by clicking on "New Project" in the menu bar, selecting "Practice / Just for fun" from the dropdown, choosing file "fixtures/cdisc_files/E1221400.xml", and clicking the "Create Project" button
    And I click on the second link labeled "Manage"
    Then I should see "External Modules - Project Module Manager"
    When I click on the button labeled "Enable a module"
    And I click on the button labeled "Enable" in the row labeled "Versioning - v1.2.0"
    Then I should see "Versioning - v1.2.0"
    Given I click on the button labeled "Configure"
    Then I should see "Configure Module"
    When I enter "crfver" into the input field labeled "Provide the suffix"
    And I enter "3" into the input field labeled "The current crf version"
    Then I click on the button labeled "Save"
    Then I should see "Versioning - v1.2.0"

    # Alert: the tag in both the subject and the body
    When I click on the link labeled "Alerts & Notifications"
    And I click on the button labeled "Add New Alert"
    Then I should see "Create new alert"
    And I enter "Pipe check alert" into the input field labeled "Title of this alert"
    And I select '"Data Types" (Event 1 (Arm 1: Arm 1))' on the dropdown field for alert form name
    And I enter "pipecheck@example.com" into the input field labeled "Or manually enter emails"
    Then I enter "Piped alert: [em-project-setting-value:versioning:current-project-version]" into the alert message
    And I enter "Pipe check [em-project-setting-value:versioning:current-project-version]" into the input field labeled "Subject"
    When I click on the button labeled "Save"
    Then I should see "New alert created"

    # Field label + @DEFAULT
    Given I click on the link labeled "Add / Edit Records"
    When I click on the button labeled "Add new record for the arm selected above"
    And I click the bubble to add a record for the "Data Types" longitudinal instrument on event "Event 1"
    Then I should see "3" in the data entry form field "CRF Versioning"
    And I should see "Piped label: 3"
    And I click on the button labeled "Save & Exit Form"

    # PDF of the record. (A BLANK instrument PDF never pipes: Classes/PDF.php only pipes labels
    # when there is a record, for every smart variable, so it would show the raw tag.)
    Given I click on the link labeled "Record Status Dashboard"
    And I click on the link labeled "1"
    When I click on the button labeled "Choose action for record"
    And I click on the link labeled "Download PDF of record data for all instruments/events"
    Then I should see the following values in the downloaded PDF
      | Piped label: 3 |

    # Alert email
    Given I open Email
    Then I should see an email for user "pipecheck@example.com" with subject "Pipe check 3"
    When I open the email for user "pipecheck@example.com" with subject "Pipe check 3"
    Then I should see "Piped alert: 3" in the email body

  Scenario: A value with an HTML special character renders once-escaped everywhere
    # validateSettings() only accepts numbers, so write the value straight to the database.
    Given I login to REDCap with the user "Test_Admin"
    When I click on the link labeled "My Projects"
    And I click on the link labeled "E.122.1400"
    And I set the Versioning project setting "current-project-version" to "1.0 & draft" in the database for the current project

    # Field label + @DEFAULT: a double escape would show "&amp;" and fail the positive checks
    Given I click on the link labeled "Add / Edit Records"
    When I click on the button labeled "Add new record for the arm selected above"
    And I click the bubble to add a record for the "Data Types" longitudinal instrument on event "Event 1"
    Then I should see "1.0 & draft" in the data entry form field "CRF Versioning"
    And I should see "Piped label: 1.0 & draft"
    And I should NOT see "&amp;"
    And I click on the button labeled "Save & Exit Form"

    # PDF of the record
    Given I click on the link labeled "Record Status Dashboard"
    And I click on the link labeled "2"
    When I click on the button labeled "Choose action for record"
    And I click on the link labeled "Download PDF of record data for all instruments/events"
    Then I should see the following values in the downloaded PDF
      | Piped label: 1.0 & draft |
    And I should NOT see the following values in the downloaded PDF
      | &amp; |

    # Alert email
    Given I open Email
    Then I should see an email for user "pipecheck@example.com" with subject "Pipe check 1.0 & draft"
    When I open the email for user "pipecheck@example.com" with subject "Pipe check 1.0 & draft"
    Then I should see "Piped alert: 1.0 & draft" in the email body
