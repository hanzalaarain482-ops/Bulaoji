# Technician 3-step verification + City franchises

Both have their own on/off switch in Admin > App Features (New Features): **Technician 3-step verification** and
**City franchises (city admins)**. Database columns are added automatically on the first page load (setting `fr_schema`).

## Technician 3-step verification (`tech_verify`)
1. **Online form** (technician/register.php): name, father's name, last name, caste, date of birth, CNIC, address,
   city, profile photo, CNIC front/back, police certificate, employer letter, skill certificate, up to 3 other documents.
   Admin > Technician verification sets each document as Required / Optional / Hidden, the minimum age and an office address.
2. **Office visit**: the city admin checks the documents ("Step 1: documents OK") and the technician is asked to visit the
   office (each city's office address, phone and timing are set in Admin > City franchises). After the visit the city admin
   presses "Step 2: office verification done".
3. **Final approval** by the super admin. Only then the technician app (online, jobs, wallet) unlocks. Before that the
   technician can only see the status page, documents and notifications.

## City franchises (`franchise`)
- Cities are the list in Admin > City-based fares (Karachi, Lahore, Islamabad / Rawalpindi, Hyderabad ...).
- Admin > City franchises: add a **city admin** (phone + password + city), move an admin to another city or make them a
  super admin, set each city's office, see technicians / customers / waiting / orders per city.
- A city admin logs in like any admin and only sees their city: own dashboard, live map, orders, technicians, customers
  and verification. Settings, money, CMS, features and other admin pages show "Super admin only".
- Orders get a city from their location, customers get the city of their first order (or pick it in Profile),
  technicians pick it in the sign-up form. Super admins can filter lists by city.
- Turning the switch off hides the city screens, but a city admin stays limited to their city. To give one full access,
  set them to "All cities (super)".
