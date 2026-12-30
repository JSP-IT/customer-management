# Files: import and export

What the application reads and writes as files. Everything here works in every operating mode, also without the suite.

## Limits

| File | Size | Rows |
| --- | --- | --- |
| CSV to import | 2 MB, 60 columns | 5,000 customers |
| Export document of another app | 8 MB | 5,000 customers |
| Project reference file | 2 MB | 5,000 customers |

A file over the limit is refused as a whole. Texts that are longer than the field allows are handled as below.

## How an import goes

1. The file is read, or customers are chosen in another app's directory. Nothing is added yet.
2. For a CSV file you choose what each column is. Familiar headings in Finnish and English are recognized.
3. The preview shows every customer, what was found, and what will be done. A customer that looks like one that is here, or
   that is twice in the source, is **left out** unless you choose otherwise. The same means, in this order: brought here
   already, the same business ID, customer number, email address, or name without the company form.
4. For each you choose **Add as a new customer**, **Fill in what is missing here** (only for one that looks alike; what is
   here is never replaced) or **Leave out**.
5. After the confirmation everything is done at once, or nothing if something fails.
6. The comparison shows for every customer what came in and which details differ from the source, also those left out because
   they were not valid.

Each user sees their own imports, and administrators everybody's. Imports are removed after 30 days; the customers stay.

- A row without a name, or with a name that is too long, cannot be brought.
- Another detail that is not valid (an email address, a web address, a payment term over 365 days, a text that is too long) is
  left out, and the preview tells which.
- A wrong check digit in a Finnish business ID is only a warning.
- A category is used if there is one with the same name here. New ones are not added. New tags are added.
- A customer number that another customer already has is not given twice.

## CSV

The first row has the headings. The separator can be a semicolon, a comma or a tab, and the text UTF-8 or Windows-1252.

| Detail | At most | Headings that are recognized, for example |
| --- | --- | --- |
| Name (required) | 200 | `Name`, `Customer`, `Company`, `Nimi`, `Asiakas`, `Yritys` |
| Type | | `Type`, `Laji`: `person`, `private person`, `henkilö` and `yksityishenkilö` are people, anything else an organisation |
| Business ID | 50 | `Business ID`, `VAT number`, `Y-tunnus` |
| Customer number | 40 | `Customer number`, `Asiakasnumero` |
| Email, Billing email | 255 | `Email`, `Sähköposti`, `Billing email`, `Laskutussähköposti` |
| Phone | 50 | `Phone`, `Puhelin` |
| Website | 255 | `Website`, `Verkkosivusto` |
| Address, Billing address | 500 | `Address`, `Osoite`, `Billing address`, `Laskutusosoite` |
| Payment term, days | 0–365 | `Payment term`, `Maksuehto`: `14`, `14 days` |
| Category | 100 | `Category`, `Luokka` |
| Tags | 20 tags of 50 | `Tags`, `Tunnisteet`, separated by commas |
| Notes | 5,000 | `Notes`, `Muistiinpanot` |
| Contact person, title, email, phone | 150, 100, 255, 50 | `Contact person`, `Yhteyshenkilö`, `Contact email` |
| Source app, source id, source link | 40, 80, 500 | `Source app`, `Source id`, `Source link` |

**Export as CSV** on the customer list writes the filtered customers in UTF-8 with the headings of your language, separated by
semicolons in Finnish and commas in English. It has the details above for the customer and its main contact, the id
(`customer:12`) and whether the customer is active or archived. The same file can be imported again: the customers are then
recognized. A cell that starts with `=`, `+`, `-`, `@`, a tab or a carriage return gets an apostrophe in front, so that a
spreadsheet does not run it as a formula; the import takes the apostrophe off.

The CSV file has only the main contact, and no history. For all data use the export document below or a backup.

## Customers of other apps

An administrator of Business Suite downloads an app's export document (`GET /api/suite/export`, JSON). These are read:

| App | Format | Customers in | Details | Source reference |
| --- | --- | --- | --- | --- |
| Quotation Calculator | `quotation-calculator-suite-export` 1 | `data.customers` | Name, business ID, contact person, email, phone, address, notes | `customer:<id>` |
| Contract Reminder | `contract-reminder-suite-export` 1 | `data.partners` | The same and the website | `partner:<id>` |
| Timesheet | `timesheet-suite-export` 1 | `data.customers` | Name and business ID | `timesheet-customer:<id>` |

The rest of the document is not read or kept. The document does not have the addresses of the pages, so the references from it
have no link. The ones that are brought directly from an app's directory have.

## Project reference file

For an app without a server, such as Mileage Tracker: the names and ids of the customers you choose, and nothing else.

```json
{
  "format": "business-suite/project-references",
  "version": 1,
  "app": "customer-management",
  "exportedAt": "2026-03-10T07:00:00Z",
  "customers": [
    { "app": "customer-management", "id": "customer:12", "name": "Asunto Oy Koivurinne" }
  ],
  "projects": []
}
```

The file is made on the page **Project reference file**, which opens from the customer list. It is defined in the suite's
[integration contract](https://github.com/JSP-IT/jsp-business-suite/blob/main/docs/integration.md).

## All data

`GET /api/suite/export` (the `admin` role, with single sign-on) gives everything as one JSON document,
`customer-management-suite-export` version 1. Business Suite uses it for moving to another installation.

- `users`: `ref`, `email`, `name`, `active` and `prefs.locale`. No passwords, roles or single sign-on subjects.
- `data.settings`: `organizationName`.
- `data`: the lists `categories`, `tags`, `customers`, `contacts`, `customerTags`, `activities`, `references`, `distinctions`
  (pairs found to be different customers) and `auditEvents`. The field names are the columns in camelCase, times are in UTC
  (RFC 3339) and dates `YYYY-MM-DD`. Merged customers are there with `mergedIntoId`.
- `counts`: the number of records in each list.

`POST /api/suite/import` takes the document into an installation without customers, all or nothing: people are matched by email
address or created without a password as viewers, the ids stay the same, and links to other suite apps are changed with
`urlRewrites`. Example data and imports in progress are not exported. At most 64 MB.
