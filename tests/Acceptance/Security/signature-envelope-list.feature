Feature:
    Ability to list signature envelopes in web

    Scenario: As admin I can see the list of signature requests with their signers
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-list-1" and account "mycompany" and 3 signers and token "env-list-token-1" exists
        Given completed signature envelope with id "env-list-2" and account "mycompany" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures"
        Then the response status should be 200
        Then I see a table with 3 rows
        Then I see a text "Signer 1 +2"
        Then I see a text "0/3 firmas"
        Then I see a text "2/2 firmas"
        Then I see a link "Solicitudes anteriores" to "/es/admin/signature-requests"

    Scenario: As normal user I can't access the list of signature requests
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/admin/signatures"
        Then the response status should be 403
