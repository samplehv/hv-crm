<?php

/*
 * HV CRM business rules in one place. The UI and server-side validation both
 * read from here, so a stage rule is never duplicated in a view.
 * Assumptions made before HV confirmed them are marked "ASSUMPTION".
 */
return [

    'roles' => [
        'admin' => 'Admin',
        'director' => 'Director',
        'sales_manager' => 'Sales manager',
        'sales_engineer' => 'Sales engineer',
    ],

    // Admin and director always hold every permission (decided by mmb, 11 Dec 2026).
    'super_roles' => ['admin', 'director'],

    // Which records a role sees by default. Admin can change this for manager/engineer.
    'scopes' => ['all' => 'All branches', 'branch' => 'Own branch', 'own' => 'Own records only'],

    // Editable by admin on the Roles screen (for sales_manager and sales_engineer).
    'permissions' => [
        'scope' => ['label' => 'Records they see', 'type' => 'scope', 'defaults' => ['sales_manager' => 'branch', 'sales_engineer' => 'own']],
        'projects.create' => ['label' => 'Create projects', 'defaults' => ['sales_manager' => true, 'sales_engineer' => true]],
        'projects.reassign' => ['label' => 'Change project owner (within what they see)', 'defaults' => ['sales_manager' => true, 'sales_engineer' => false]],
        'projects.share' => ['label' => 'Share a project with an engineer', 'defaults' => ['sales_manager' => true, 'sales_engineer' => false]],
        'projects.delete' => ['label' => 'Delete projects', 'defaults' => ['sales_manager' => false, 'sales_engineer' => false]],
        'clients.edit' => ['label' => 'Add and edit clients', 'defaults' => ['sales_manager' => true, 'sales_engineer' => true]],
        'quotes.margin' => ['label' => 'See cost and margin on quotes', 'defaults' => ['sales_manager' => true, 'sales_engineer' => false]],
        'quotes.approve' => ['label' => 'Approve quotes', 'defaults' => ['sales_manager' => false, 'sales_engineer' => false]],
        'reports.view' => ['label' => 'See reports', 'defaults' => ['sales_manager' => true, 'sales_engineer' => false]],
        'export.data' => ['label' => 'Export to Excel (logged)', 'defaults' => ['sales_manager' => false, 'sales_engineer' => false]],
        'targets.set' => ['label' => 'Set monthly targets (own branch engineers)', 'defaults' => ['sales_manager' => true, 'sales_engineer' => false]],
        'import.data' => ['label' => 'Import clients, contacts and projects from Excel', 'defaults' => ['sales_manager' => false, 'sales_engineer' => false]],
        'service.edit' => ['label' => 'Add and update AMCs and service tickets', 'defaults' => ['sales_manager' => true, 'sales_engineer' => true]],
        'catalogue.edit' => ['label' => 'Edit the price list', 'defaults' => ['sales_manager' => false, 'sales_engineer' => false]],
        'quotes.email' => ['label' => 'Email approved quotes to clients (logged)', 'defaults' => ['sales_manager' => true, 'sales_engineer' => true]],
    ],

    // ASSUMPTION (B4): the 8 tender stages as drafted for Amit. "requires" lists
    // what must be filled to ENTER the stage. Special keys: quote, approved_quote, emd, pbg.
    'pipelines' => [
        'tender' => [
            'label' => 'Tender',
            'stages' => [
                'enquiry' => ['label' => 'Enquiry', 'p' => 10, 'requires' => ['client_id', 'source', 'requirement_type'],
                    'tips' => ['Note the tender portal and ID as soon as you see it', 'Find out who the consultant is']],
                'qualified' => ['label' => 'Qualified', 'p' => 20, 'requires' => ['value', 'owner_id', 'tender_ref', 'go_decision'],
                    'tips' => ['Record the go / no-go decision and who made it', 'Download the full tender document']],
                'survey_boq' => ['label' => 'Site survey & BOQ', 'p' => 35, 'requires' => ['survey_date', 'survey_engineer_id', 'quote'],
                    'tips' => ['Take site photos at check-in', 'Start BOQ R0 from the rate list']],
                'bid_submitted' => ['label' => 'Bid submitted', 'p' => 50, 'requires' => ['bid_submitted_on', 'emd', 'approved_quote'],
                    'tips' => ['Confirm EMD mode with accounts', 'Upload the signed bid cover letter']],
                'technical' => ['label' => 'Technical cleared', 'p' => 60, 'requires' => ['technical_result'],
                    'tips' => ['Log every clarification the client asks for']],
                'l1' => ['label' => 'Commercial open / L1', 'p' => 80, 'requires' => ['l1_position'],
                    'tips' => ['Record competitor rates from the opening sheet']],
                'loa' => ['label' => 'Negotiation / LOA', 'p' => 90, 'requires' => ['final_value', 'loa_number', 'loa_date'],
                    'tips' => ['Check PBG amount and validity in the LOA']],
                'won' => ['label' => 'Won', 'p' => 100, 'requires' => ['po_number', 'doc:po', 'pbg', 'handover_done'],
                    'tips' => ['Hand over drawings and BOQ to the projects team']],
            ],
        ],
        'direct' => [
            'label' => 'Direct',
            'stages' => [
                'enquiry' => ['label' => 'Enquiry', 'p' => 10, 'requires' => ['client_id', 'source', 'requirement_type'], 'tips' => ['Call back within one working day']],
                'site_survey' => ['label' => 'Site survey', 'p' => 30, 'requires' => ['survey_date', 'survey_engineer_id'], 'tips' => ['Take photos and measurements']],
                'quote_sent' => ['label' => 'Quote sent', 'p' => 50, 'requires' => ['value', 'approved_quote'], 'tips' => ['Follow up within 3 days']],
                'negotiation' => ['label' => 'Negotiation', 'p' => 75, 'requires' => ['final_value'], 'tips' => ['Any new discount needs a new revision']],
                'won' => ['label' => 'Won', 'p' => 100, 'requires' => ['po_number', 'doc:po'], 'tips' => ['Collect the advance']],
            ],
        ],
    ],

    'lost' => ['label' => 'Lost', 'requires' => ['lost_reason']],

    'field_labels' => [
        'doc:po' => 'PO / LOA document (Documents tab)', 'doc:boq' => 'BOQ document (Documents tab)',
        'client_id' => 'Client', 'source' => 'Source', 'requirement_type' => 'Requirement type',
        'value' => 'Estimated value', 'owner_id' => 'Owner', 'tender_ref' => 'Tender ID or client reference',
        'go_decision' => 'Go / no-go decision', 'survey_date' => 'Survey date', 'survey_engineer_id' => 'Survey engineer',
        'quote' => 'BOQ R0 created', 'approved_quote' => 'Approved quote', 'bid_submitted_on' => 'Bid submission date',
        'emd' => 'EMD recorded', 'technical_result' => 'Technical bid result', 'l1_position' => 'L1 / L2 position',
        'final_value' => 'Final value', 'loa_number' => 'LOA or PO number', 'loa_date' => 'LOA date',
        'po_number' => 'Work order / PO number', 'pbg' => 'PBG recorded', 'handover_done' => 'Handed over to projects team',
        'lost_reason' => 'Lost reason',
    ],

    // Fields a user can fill straight from the stage checklist.
    // After a win these feed targets, incentives and reports; only admin/director change them (C-2).
    'won_locked_fields' => ['value', 'final_value', 'client_id', 'pipeline', 'loa_number', 'loa_date', 'po_number', 'l1_position', 'technical_result', 'bid_submitted_on'],

    'inline_fields' => [
        'source', 'requirement_type', 'value', 'tender_ref', 'go_decision', 'survey_date', 'survey_engineer_id',
        'bid_submitted_on', 'technical_result', 'l1_position', 'final_value', 'loa_number', 'loa_date', 'po_number', 'handover_done',
    ],

    'sources' => ['GeM', 'CPPP', 'State e-tender', 'PSU vendor list', 'Consultant', 'Architect', 'Repeat client', 'Website', 'Referral', 'Walk-in', 'Other'],
    'requirement_types' => ['VRF / VRV', 'Chiller plant', 'Ducted split', 'AHU / FCU', 'Ventilation', 'Clean room', 'Cold room', 'AMC / service', 'Retrofit', 'Other'],
    'sectors' => ['Government', 'PSU', 'Defence', 'Healthcare', 'Education', 'Hospitality', 'Commercial', 'Industrial', 'Residential'],
    'portals' => ['GeM', 'CPPP', 'IREPS', 'DefProc', 'State portal', 'Client portal', 'Offline'],
    'technical_results' => ['cleared' => 'Cleared', 'not_cleared' => 'Not cleared'],
    'l1_positions' => ['L1', 'L2', 'L3', 'L4+'],
    'lost_reasons' => ['Price', 'Technical', 'Tender cancelled', 'No bid', 'Other'],
    'activity_types' => ['call' => 'Call', 'whatsapp' => 'WhatsApp', 'meeting' => 'Meeting', 'site_visit' => 'Site visit', 'email' => 'Email', 'note' => 'Note'],
    'outcomes' => ['Connected', 'No answer', 'Call back', 'Interested', 'Sent details', 'Not interested'],
    'guarantee_modes' => ['DD', 'BG', 'Online', 'FDR', 'Exempt (MSE)'],
    // GST 2.0 (from 22 Sep 2025): most HVAC goods (HSN 8415) and services are 18%. 12 and 28 kept for older quotes.
    'gst_rates' => [0, 5, 12, 18, 28, 40],
    'units' => ['Nos', 'Set', 'TR', 'Rmt', 'Sqm', 'Kg', 'Lot', 'Job'],
    'quote_sections' => ['Outdoor units', 'Indoor units', 'Ducting', 'Piping', 'Insulation', 'Grilles & diffusers', 'Electrical', 'Controls', 'Installation', 'General'],

    // mmb, 11 Dec 2026: approvals go to the director (admin has the same power).
    // ASSUMPTION (B9): a quote needs approval if discount > 10% or total > ₹50 lakh.
    'approval' => [
        'max_discount_pct' => 10,
        'max_total' => 50_00_000,
        'min_margin_pct' => 12, // warn below this (ASSUMPTION, C6)
    ],

    // Forecast categories (as in Salesforce/Zoho). Blank = from the stage: 80%+ Commit, 50%+ Best Case, else Pipeline.
    'forecast_categories' => ['Commit', 'Best Case', 'Pipeline', 'Omitted'],

    'stale_days' => 14,

    // ASSUMPTION (J1-J3): alerts in the CRM (bell) and one morning summary email;
    // bids due within 24 h are emailed at once; stale deals escalate to the manager.
    'alerts' => [
        'bid_due_days' => 3,
        'bid_urgent_hours' => 24,
        'guarantee_days' => [30, 15, 7, 1],
        'escalate_stale_days' => 21,
        'summary_time' => '09:00',
    ],

    // ASSUMPTION (J4-J6): files per project. Deleting is admin/director only, soft and logged.
    'documents' => [
        'categories' => ['tender' => 'Tender document', 'boq' => 'BOQ', 'drawing' => 'Drawing', 'quote' => 'Quotation', 'po' => 'PO / LOA', 'guarantee' => 'EMD / PBG', 'photo' => 'Site photo', 'other' => 'Other'],
        'extensions' => ['pdf', 'xlsx', 'xls', 'csv', 'docx', 'doc', 'jpg', 'jpeg', 'png', 'webp', 'dwg', 'dxf'],
        'max_kb' => 25 * 1024,
        // Production: a private S3 bucket in ap-south-1 (Mumbai). Locally: storage/app/private.
        'disk' => env('CRM_DOCUMENTS_DISK', 'local'),
    ],

    // ASSUMPTION (J9-J12): site visit photo optional; WhatsApp from the engineer's own
    // phone (click-to-chat); templates only after the contact's WhatsApp consent is recorded.
    'field' => [
        'visit_photo_required' => false,
        'visit_photos_max' => 6,
        'photo_types' => ['jpg', 'jpeg', 'png', 'webp'], // HEIC can't be shown in browsers; phones convert to JPEG on upload (C-7)
    ],
    // {name} contact, {project}, {me} the engineer, {company}. Plain text only.
    'whatsapp_templates' => [
        'visit' => ['label' => 'Confirm site visit', 'text' => "Namaste {name} ji, this is {me} from {company}. I'd like to visit the site for {project} tomorrow. Please let me know a suitable time."],
        'quote' => ['label' => 'Quote follow-up', 'text' => "Namaste {name} ji, {me} from {company} here. Following up on our quotation for {project}. Happy to clarify anything or revise as needed."],
        'prebid' => ['label' => 'Pre-bid queries', 'text' => "Namaste {name} ji, {me} from {company}. We have a few pre-bid queries on {project}. Could we take 10 minutes on a call today?"],
        'thanks' => ['label' => 'Thank you after meeting', 'text' => "Thank you for your time today, {name} ji. As discussed, we will share the details for {project} shortly. Regards, {me}, {company}."],
    ],
    'company_name' => env('CRM_COMPANY_NAME', 'HV Airconditioning'),

    // Letterhead and GST details on quotes. Placeholders until HV confirms them (K1).
    'company' => [
        'legal_name' => env('CRM_COMPANY_LEGAL_NAME', 'HV Airconditioning Systems Pvt. Ltd.'),
        'gstin' => env('CRM_COMPANY_GSTIN', '[HV GSTIN]'),
        'address' => env('CRM_COMPANY_ADDRESS', '[HV registered address]'),
        'state' => env('CRM_COMPANY_STATE', 'Delhi'), // same state as place of supply = CGST + SGST, else IGST
        'phone' => env('CRM_COMPANY_PHONE', '[HV phone]'),
        'email' => env('CRM_COMPANY_EMAIL', '[HV sales email]'),
        'quote_terms' => "Prices are ex-works unless stated. GST extra as shown.\nPayment: as agreed in the order.\nDelivery: 4 to 6 weeks from a clear order and advance.\nWarranty: as per manufacturer, from the date of commissioning.",
    ],

    // DPDP notice (privacy page). Placeholders until HV names its grievance officer.
    'privacy' => [
        'grievance_officer' => env('CRM_GRIEVANCE_OFFICER', '[Grievance officer name, to be confirmed by HV]'),
        'grievance_email' => env('CRM_GRIEVANCE_EMAIL', '[grievance email, to be confirmed by HV]'),
    ],

    'states' => ['Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chhattisgarh', 'Delhi', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh', 'Jammu and Kashmir', 'Jharkhand', 'Karnataka', 'Kerala', 'Ladakh', 'Madhya Pradesh', 'Maharashtra', 'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Puducherry', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal', 'Andaman and Nicobar Islands', 'Chandigarh', 'Dadra and Nagar Haveli and Daman and Diu', 'Lakshadweep'],

    // After-sales. ASSUMPTION (K-questions): response targets by priority, AMC reminder days.
    'service' => [
        'sla_hours' => ['critical' => 4, 'high' => 24, 'normal' => 48, 'low' => 96],
        'amc_renewal_days' => [60, 30, 15, 7, 0],
    ],

    // ASSUMPTION (J13-J17): monthly targets by order value (and optional order count) per
    // person, on the April-March year; managers see their own branch; monthly report to
    // director and admin on the 1st.
    'monthly_report' => ['day' => 1, 'time' => '09:00'],

    // ASSUMPTION (J7-J8): import merges by client name / contact phone or email, skips
    // a project that already exists for that client, owner = "Owner email" column or the importer.
    // Where a contact's details came from (DPDP). "Imported (HV records)" is set by Excel import.
    'contact_sources' => ['Visiting card', 'Tender document', 'Phone call', 'Website', 'Referral', 'Site visit', 'Email', 'Imported (HV records)', 'Other'],

    'import' => ['max_rows' => 2000, 'max_kb' => 5 * 1024],
    'alert_days' => [30, 15, 7],

    // Admin/director get an emailed code on a new device; trusted for this many days.
    'login_code_minutes' => 10,
    'trusted_device_days' => 30,
    // Load balancer IPs/CIDRs, comma-separated (production: the LB subnet). Empty = trust none.
    'trusted_proxies' => env('TRUSTED_PROXIES', ''),

    'idle_timeout_minutes' => (int) env('CRM_IDLE_TIMEOUT', 30), // ASSUMPTION (E7)
];
