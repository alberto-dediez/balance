Feature:
    I want to make sure that the software allows to register a signature request with several signers

    Scenario: As an admin, I can access the registration of signature requests
        Given account "Test Account" with id "00000000-0000-0000-0000-000000000001" exists
        Given user "admin@dediez.software" with role "ROLE_ADMIN" of account "00000000-0000-0000-0000-000000000001" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/register"
        Then the response status should be 200
        Then I see a form
        Then I see a text "Firmantes"
        Then I see a text "Añadir firmante"

    Scenario: As normal user I can't register signature requests
        Given account "Test Account" with id "00000000-0000-0000-0000-000000000001" exists
        Given user "admin@dediez.software" with role "ROLE_ADMIN" of account "00000000-0000-0000-0000-000000000001" exists
        Given user "user1@dediez.software" with role "ROLE_USER" of account "00000000-0000-0000-0000-000000000001" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/admin/signatures/register"
        Then the response status should be 403

    Scenario: As an admin, I can register a signature request with several signers
        Given account "Test Account" with id "00000000-0000-0000-0000-000000000001" exists
        Given user "admin@dediez.software" with role "ROLE_ADMIN" of account "00000000-0000-0000-0000-000000000001" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/register"
        When I submit the signature request form with the file "contract.pdf" and the signers "0:Ana García:ana@example.com|3:Luis Pérez:luis@example.com"
        Then I am redirected to "/es/admin/signatures"
        Then I see a text "Solicitud de firma creada correctamente"
        Then I see a text "0/2 firmas"

    Scenario: As an admin, I can't register a signature request with a repeated signer
        Given account "Test Account" with id "00000000-0000-0000-0000-000000000001" exists
        Given user "admin@dediez.software" with role "ROLE_ADMIN" of account "00000000-0000-0000-0000-000000000001" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/register"
        When I submit the signature request form with the file "contract.pdf" and the signers "0:Ana García:ana@example.com|1:Ana Duplicada:ana@example.com"
        Then the response status should be 200
        Then I see a text "El firmante ana@example.com está repetido."

    Scenario: As an admin, I can't register a signature request without a document
        Given account "Test Account" with id "00000000-0000-0000-0000-000000000001" exists
        Given user "admin@dediez.software" with role "ROLE_ADMIN" of account "00000000-0000-0000-0000-000000000001" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/register"
        When I submit the signature request form without file and the signers "0:Ana García:ana@example.com"
        Then the response status should be 200
        Then I see a text "Por favor, selecciona un fichero."

    Scenario: As an admin, I can't register a signature request with a document that is not a PDF
        Given account "Test Account" with id "00000000-0000-0000-0000-000000000001" exists
        Given user "admin@dediez.software" with role "ROLE_ADMIN" of account "00000000-0000-0000-0000-000000000001" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/register"
        When I submit the signature request form with the file "contract.txt" and the signers "0:Ana García:ana@example.com"
        Then the response status should be 200
        Then I see a text "Por favor, sube un fichero PDF válido."
