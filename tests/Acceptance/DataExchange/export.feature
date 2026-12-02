Feature:
    Ability to export entities as spreadsheet files

    Scenario: As admin I can access the export screen
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/users/export"
        Then the response status should be 200

    Scenario: As a normal user I cannot access the export screen
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/users/export"
        Then the response status should be 403

    Scenario: As an owner I cannot access the users export screen
        Given account "mycompany" with id "f3c2a1b4-5d6e-4f70-8a9b-0c1d2e3f4a5b" exists
        And user "owner@dediez.software" with role "ROLE_OWNER" of account "f3c2a1b4-5d6e-4f70-8a9b-0c1d2e3f4a5b" exists
        When I am logged as "owner@dediez.software"
        When I go to "/es/users/export"
        Then the response status should be 403

    Scenario: As an owner I cannot register a users exportation
        Given account "mycompany" with id "f3c2a1b4-5d6e-4f70-8a9b-0c1d2e3f4a5b" exists
        And user "owner@dediez.software" with role "ROLE_OWNER" of account "f3c2a1b4-5d6e-4f70-8a9b-0c1d2e3f4a5b" exists
        When I am logged as "owner@dediez.software"
        When I send a "POST" request to "/es/users/export"
        Then the response status should be 403
        And there are 0 exportations

    Scenario: An unknown export type returns 404
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/unknown/export"
        Then the response status should be 404
