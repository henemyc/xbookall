# Flutter — Enquiry (Leads) feature

Copy these files into the Flutter project, then run `flutter pub get` (no new
packages needed — uses dio, riverpod, google_fonts, intl, url_launcher already
in pubspec) and `flutter run`.

## New files
| Path | Purpose |
|---|---|
| `lib/features/enquiries/models/enquiry.dart` | `Enquiry`, `EnquiryFollowup`, `EnquiryStats`, `EnquiryMeta`, `EnquiryCatalog` (labels/colours/icons; mirrors server catalog) |
| `lib/features/enquiries/providers/enquiries_provider.dart` | `enquiriesProvider` (list + filters + stats + paging + mutations), `enquiryMetaProvider` (plans/staff/catalog), `enquiryErrorMessage()` |
| `lib/features/enquiries/widgets/enquiry_widgets.dart` | `FilterPill`, `ChipSelector`, `PickerField`, `FollowupDueLabel`, `InfoRow`, `FormSectionTitle`, `EnquiryFmt` |
| `lib/features/enquiries/screens/enquiries_list_screen.dart` | Pipeline hero (open leads + conversion ring), tappable stat tiles (Due today / Overdue / Hot / On trial), search, due chips, filter sheet (status/priority/source/assignee/sort), infinite scroll, cards with call / WhatsApp |
| `lib/features/enquiries/screens/enquiry_form_screen.dart` | Add / edit form (contact, priority, source, plan, expected join, preferred time, next follow-up with quick picks, assign, collapsible “more”) |
| `lib/features/enquiries/screens/enquiry_detail_screen.dart` | Gradient hero, quick actions (Call / WhatsApp / Assign / Status), follow-up banner, details, activity timeline, **Log follow-up** sheet, **Change status** sheet (lost reason / trial dates), **Assign** sheet, **Convert to member** |

## Modified files
| Path | Change |
|---|---|
| `lib/core/api/api_client.dart` | Added enquiry endpoints at the bottom: `getEnquiries, getEnquiryStats, getEnquiryMeta, getEnquiry, createEnquiry, updateEnquiry, deleteEnquiry, addEnquiryFollowup, setEnquiryStatus, assignEnquiry, getEnquiryConvertPrefill, markEnquiryConverted` |
| `lib/features/members/screens/add_member_screen.dart` | New optional params `prefill` + `enquiryId`. Prefills name/phone/email/gender/address/plan/trainer/start date/goal; after member is created calls `POST /enquiries/{id}/converted`. Title becomes “Convert to Member”. Normal “Add Member” flow unchanged. |
| `lib/main.dart` | Import; admin page index **17 = Enquiries** (`_adminPages`, `_adminTitles`), staff guard `enquiries.view` (`_staffAdminPages`, `_staffCanIndex` map), drawer item “Enquiries” under MAIN (admin) and STAFF AREA (staff), push tap: `type=enquiry_followups` / `route=/enquiries` → index 17 |

## Flow
1. Drawer → Enquiries (index 17). Staff need `enquiries.view`; FAB needs `enquiries.create`; edit/log/status/assign need `enquiries.edit`; delete needs `enquiries.delete`; convert needs `enquiries.edit` + `members.create`.
2. Tap a stat tile or due chip → list filters instantly (server-side).
3. Detail → **Log follow-up** (type, outcome → suggested status, remark, next follow-up quick picks) → timeline updates.
4. **Convert to member** → `GET /enquiries/{id}/convert` → opens AddMemberScreen prefilled → member created via the normal `POST /members` (invoices/WhatsApp welcome work as usual) → `POST /enquiries/{id}/converted` → enquiry shows green “Converted” banner.
5. Push `enquiry_followups` (09:00 reminder) opens the Enquiries list.
