Feature:
    Ability to see the detail of a signature envelope in web

    Scenario: As admin I can see a partially signed request
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-show-1" and account "mycompany" where the first of 2 signers has signed and the second has token "env-show-token-1" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/env-show-1"
        Then the response status should be 200
        Then I see a text "Firmado parcialmente"
        Then I see a text "Signer 1"
        Then I see a text "Signer 2"
        Then I see a text "Firmado"
        Then I see a text "Pendiente"
        Then I do not see a text "Descargar documento de evidencias"

    Scenario: As admin I can download the audit trail of a completed request
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "mycompany" exists
        Given completed signature envelope with id "env-show-2" and account "mycompany" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/env-show-2"
        Then the response status should be 200
        Then I see a text "Descargar documento de evidencias"
        Then I see a text "La firma es válida."

    Scenario: The detail returns 404 for a non existent request
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/does-not-exist"
        Then the response status should be 404

    Scenario: As normal user I can't see the detail
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given account "MyCompany" with id "mycompany" exists
        Given completed signature envelope with id "env-show-3" and account "mycompany" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/admin/signatures/env-show-3"
        Then the response status should be 403
