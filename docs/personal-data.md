# Personal data

What Customer Management holds about people, who sees it, and how it is removed. This page helps an organisation that uses
the application to keep its own records about the processing of personal data. It is not legal advice.

The organisation that runs the application decides why and how long the details are kept: it is the controller. JSP-IT
Solutions does not get any data from the application.

## What is held

| About | Details | Why |
| --- | --- | --- |
| Customers who are people | Name, customer number, email address, phone number, website, addresses, billing address and email address, payment term, category, tags and notes | To serve the customer |
| Contacts of customers | Name, title, email address and phone number | To reach the customer |
| Both | Notes, calls, emails, meetings and visits that the users write down | To know what has been agreed |
| Users | Name, email address, role, language, last sign-in, and a password hash or the subject of single sign-on | To sign in |
| Audit log | Who did what and when to which customer: the customer's id and the names of the changed fields | To see who has changed or exported something |
| Imports | A copy of the details in the source, until the import is removed | To choose, and to compare afterwards |

Organisations' business IDs and general addresses are usually not personal data. The free texts can be: write only what the
work needs. **Do not write information about health or other special categories, and no identity numbers.**

## Who sees it

- Every user sees every customer. There is no field for something that only some may see.
- Editors and administrators can export customers to a CSV file and import them. Exports are in the audit log.
- A customer's page shows everyone who has changed it and when. Only administrators see the whole audit log and delete
  customers permanently.
- In Business Suite the other apps get customers' names, business IDs, customer numbers, contact person, addresses, email
  addresses, phone numbers and payment terms, with the token of a person who uses this application too. **Notes are not
  given to other apps**, and neither are the other contacts of a customer.
- An app that has copied a customer's details to its own record, such as a contract, keeps that copy.
- The project reference file has only names and ids of the customers you choose.

## How long

Nothing is deleted automatically, except the imports: they and their copies of the details are removed after 30 days, the next
time someone opens the dashboard or the imports, or at once with **Remove this import now**. An uploaded CSV file is not kept after its columns have been chosen.

- **Archive** a customer you do not serve now. It is still there and can be found.
- **Delete permanently** (administrators) when the details must go, for example because the person asks for it.

## What a permanent deletion does

An administrator opens **Delete permanently** on the customer's page, sees what will be deleted, types the customer's name and
confirms. Then these are gone from the database, and there is no undo:

- the customer with its contacts, notes and references to other apps;
- the customers that were merged into it, which still had their old details;
- its rows in imports.

The audit log keeps that a customer with this id was deleted, when and by whom. It has never had the customer's name or other
details. The id is not given to another customer.

What the application cannot remove:

- **Backups**: delete old backups as your own rules say. After restoring one, delete the customer again: the audit log of the
  newer database tells the id.
- **Files that were exported**, and the records of other apps. The page reminds about both.
- **The web server's log**: it has the addresses of opened pages, and a search is a part of the address.

## A person asks for their own details

Search with the name, and look at the customer's page and at the pages of companies where the person is a contact: the search
finds contacts too. The page has everything the application holds about the customer. For a file, filter the customer list and
use **Export as CSV**: it has the customer's details, notes and main contact. The other contacts and the history are on the page,
which can be printed.
