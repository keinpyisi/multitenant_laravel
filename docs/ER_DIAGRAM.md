# Tenant Entity Relationship Diagram (Detailed)

This diagram contains **all detected tables** (approx 97) with **all columns** from the tenant migration files.

```mermaid
erDiagram
    %% =========================================================
    %% 1. CORE & AUTHENTICATION & SYSTEM
    %% =========================================================
    tenants {
        bigint id PK
        string tenent_unique_key
        string client_name
        string account_name
        string domain
        string database
        string kana
        string genre
        string person_in_charge
        string tel
        string address
        string post_code
        string fax_number
        string e_mail
        string homepage
        string logo
        string support_mail
        string note
        int insert_user_id
        int update_user_id
        boolean del_flag
    }

    users {
        bigint id PK
        string login_id
        string user_name
        bigint supplier_id FK
        bigint tenant_id
        timestamp last_login_at
        int failed_logins
        timestamp locked_until
        int update_user_id
        string sso_token_hash
        timestamp sso_token_used_at
        timestamp last_activity_at
    }

    front_users {
        bigint id PK
        string login_id
        string email
        string user_name
        string password
        bigint tenant_id
        string note
        boolean del_flag
    }

    password_reset_tokens {
        string email PK
        string token
        timestamp created_at
    }

    sessions {
        string id PK
        bigint user_id FK
        string ip_address
        string user_agent
        text payload
        int last_activity
    }

    personal_access_tokens {
        bigint id PK
        string tokenable_type
        bigint tokenable_id
        string name
        string token
        text abilities
        timestamp last_used_at
        timestamp expires_at
    }

    tenant_login_histories {
        bigint id PK
        bigint user_id FK
        string ip_address
        string user_agent
        timestamp logged_in_at
        string system_name
        string sso_accessed_time
    }

    recent_activities {
        bigint id PK
        bigint user_id FK
        string type
        text message
        json meta
    }

    %% Permissions (Spatie)
    permissions {
        bigint id PK
        string name
        string guard_name
    }
    roles {
        bigint id PK
        string name
        string guard_name
        bigint team_id
    }
    model_has_permissions {
        bigint permission_id FK
        string model_type
        bigint model_id
    }
    model_has_roles {
        bigint role_id FK
        string model_type
        bigint model_id
    }
    role_has_permissions {
        bigint permission_id FK
        bigint role_id FK
    }

    %% Jobs & Cache
    jobs {
        bigint id PK
        string queue
        longText payload
        tinyint attempts
        int reserved_at
        int available_at
    }
    job_batches {
        string id PK
        string name
        int total_jobs
        int pending_jobs
        int failed_jobs
        longText failed_job_ids
        mediumText options
        int cancelled_at
        int finished_at
    }
    failed_jobs {
        bigint id PK
        text connection
        text queue
        longText payload
        longText exception
        timestamp failed_at
    }
    batch_log {
        bigint log_id PK
        int data_id
        string log_type
        text message
        string target_table
        bigint user_id
        boolean mark_flag
        boolean del_flag
        string job_key
    }
    cache {
        string key PK
        mediumText value
        int expiration
    }
    cache_locks {
        string key PK
        string owner
        int expiration
    }

    %% Notifications
    tenant_notifications {
        bigint id PK
        bigint user_id FK
        string type
        string title
        text message
        json meta
        timestamp read_at
        string dedupe_key
    }
    tenant_notification_reads {
        bigint id PK
        bigint notification_id FK
        bigint user_id FK
        timestamp read_at
    }
    notification_patterns {
        bigint id PK
        string name
        string store_scope
        string supplier_scope
        string hq_scope
        jsonb kinds
    }
    user_notification_api {
        bigint user_notification_api_id PK
        bigint user_id FK
        text teams_guid
        text teams_channel_id
        text zooms_webhook_url
        text zooms_token_code
    }
    user_notification_pattern {
        bigint user_notification_pattern_id PK
        bigint user_id FK
        bigint notification_pattern_id FK
    }

    %% =========================================================
    %% 2. MASTERS: LOCATION, STORE, DEPT
    %% =========================================================
    prefecture {
        bigint prefecture_id PK
        string prefecture_name
        boolean del_flag
    }
    city {
        bigint city_id PK
        string city_name
        bigint prefecture_id FK
        boolean del_flag
    }
    store_area {
        bigint store_area_id PK
        string store_area_name
        text note
        boolean del_flag
    }
    posting_area {
        bigint posting_area_id PK
        bigint city_id FK
        string area_name
        int household_count
        string latitude
        string longitude
        int posting_unit_price
        boolean del_flag
    }

    store {
        bigint store_id PK
        bigint city_id FK
        bigint store_area_id FK
        bigint prefecture_id FK
        bigint store_group_id FK
        string store_cd
        string store_name
        string store_official_name
        string store_hours
        int monthly_price
        string postal_code
        string address
        string latitude
        string longitude
        string phone_no
        int store_delivery_price
        boolean del_flag
        int used_monthly_price
        text note
        int this_month_used_amount
        string rental_delivery_day
    }
    store_group {
        bigint store_group_id PK
        string group_name
        string note
        boolean del_flag
    }
    store_tenant_define {
        bigint store_client_define_id PK
        bigint store_id FK
        string item_1_to_100
    }
    store_has_user {
        bigint user_store_id PK
        bigint user_id FK
        bigint store_id FK
    }
    store_has_posting_area {
        bigint store_posting_area_id PK
        bigint posting_area_id FK
        bigint store_id FK
    }
    user_has_store_approval {
        bigint approval_user_id PK
        bigint user_id FK
        bigint store_id FK
        boolean del_flag
    }
    dept {
        bigint dept_id PK
        string dept_cd
        string dept_name
        string note
        boolean del_flag
    }
    users_has_dept {
        bigint dept_user_id PK
        bigint user_id FK
        bigint dept_id FK
    }

    %% =========================================================
    %% 3. MASTERS: PRODUCT & CATEGORY
    %% =========================================================
    supplier {
        bigint supplier_id PK
        string supplier_key
        string supplier_name
        string note
        boolean del_flag
        int billing_closing_day
        json billing_rule
    }
    product {
        bigint product_id PK
        string product_name
        int chirashi_id
        string chirashi_thumbnail
        boolean del_flag
        string size
        bigint supplier_id FK
        string product_cd
        int inventory
        int shipping_days
        int lots
        string material
        bigint product_status_id FK
        int safety_inventory
        string description
        text note
        int billing_closing_day
        json billing_rule
        string rental_lead_time
    }
    product_tenant_define {
        bigint product_tenant_define_id PK
        bigint product_id FK
        string item_1_to_100
    }
    product_status {
        bigint product_status_id PK
        string product_status
        boolean del_flag
        jsonb type
    }
    
    product_main_categories {
        bigint id PK
        string name
        string code
        text description
        int sort_order
        boolean is_active
        string type
        bigint workflow_id FK
    }
    category {
        bigint category_id PK
        string category_cd
        string category_name
        boolean del_flag
        string category_type
        text note
        bigint product_main_category_id FK
        boolean visibility
    }
    category_relationships {
        bigint cat_relation_id PK
        bigint category_id FK
        bigint parent_category_id FK
        bigint child_category_id FK
        boolean del_flag
    }
    product_has_category {
        bigint pcs_id PK
        bigint product_id FK
        bigint category_id_1
        bigint category_id_2
        bigint category_id_3
        bigint category_id_4
        bigint category_id_5
        boolean del_flag
    }
    product_has_category_store_group {
        bigint pcs_id PK
        bigint product_main_category_id FK
        bigint store_group_id FK
        boolean del_flag
    }
    products_has_dept {
        bigint dept_products_id PK
        bigint product_id FK
        bigint dept_id FK
    }
    
    product_has_size {
        int product_has_size_id PK
        int product_product_id FK
        string size
        boolean del_flag
    }
    product_has_prices {
        bigint product_price_id PK
        bigint product_id FK
        decimal price
        int max_day
        boolean del_flag
    }
    inventory {
        bigint inventory_id PK
        bigint product_id FK
        string product_cd
        int size
        boolean del_flag
        bigint created_user
        bigint updated_user
    }
    image {
        bigint image_id PK
        string image_filename
        string image_filesize
        string image_fileext
        string image_size
        string dl_file
        string thumbnail_path
        string main_img
        boolean del_flag
    }
    product_has_image {
        bigint product_image_id PK
        bigint product_id FK
        bigint image_id FK
        int display_order
        boolean del_flag
    }
    paper {
        bigint paper_id PK
        string paper_name
        string paper_type
        string paper_size
        string printing_color_front
        string printing_color_back
        string printing_machine
        int printing_unit_price
        boolean del_flag
    }
    product_paper {
        bigint product_paper_id PK
        bigint product_id FK
        bigint paper_id FK
    }
    user_has_product_main_categories {
        bigint id PK
        bigint user_id FK
        bigint product_main_category_id FK
    }

    %% =========================================================
    %% 4. ORDER (STANDARD)
    %% =========================================================
    tax {
        bigint tax_id PK
        string tax_name
        int tax_percentage
        boolean del_flag
    }
    delivery {
        bigint delivery_id PK
        string service_name
        string description
        string api
        string request_key
        json param
        boolean del_flag
        string method
    }
    delivery_time {
        bigint delivery_time_id PK
        bigint delivery_id FK
        string delivery_time
        int delivery_time_cost
        boolean del_flag
    }
    invoice {
        bigint invoice_id PK
        bigint delivery_id FK
        string invoice_cd
        boolean del_flag
        bigint supplier_id FK
    }
    invoice_tokens {
        bigint id PK
        string code
        string token_hash
        text token_encrypted
        string order_no
        timestamp used_at
    }

    order {
        bigint order_id PK
        string order_no
        timestamp order_date
        string title
        date chirashi_sale_start_date
        date chirashi_sale_end_date
        boolean will_do_posting
        date posting_delivery_start_date
        date posting_delivery_end_date
        int store_total_unit
        date store_delivery_date
        bigint delivery_time_id FK
        int estimate_posting_cost
        int estimate_printing_cost
        int estimate_delivery_cost
        int total_estimate_cost
        int posting_cost
        int printing_cost
        int delivery_cost
        int total_cost
        bigint tax_id FK
        date data_register_end_date
        date first_time_approval_date
        date final_approval_date
        bigint user_id FK
        boolean del_flag
        text remarks
        int estimate_product_cost
        int total_product_cost
        int total_tax
        boolean over_budget
        boolean limit_budget
        bigint product_main_category_id FK
        bigint expense_category_id FK
    }
    order_tenant_define {
        bigint order_tenant_define_id PK
        bigint order_id FK
        string item_1_to_100
    }
    order_has_product {
        bigint product_order_id PK
        bigint order_id FK
        bigint product_id FK
        date delivery_date
        int quantity
        boolean supplier_confirmed
        bigint status_id FK
        date confirmed_delivery_date
        int price
        int hq_confirmed
        int deliver_confirmed
        text product_name
        text product_cd
        text supplier_name
        string status_name
        boolean store_manager_confirmed
        boolean rejected
        boolean total_cost_reduced
        boolean rejected_confirm
        boolean is_confirming
        string tracking_no
        string tracking_status
    }
    order_has_product_defined {
        bigint order_has_product_define_id PK
        bigint product_order_id FK
        string item_1_to_100
    }
    order_has_product_customized_defined {
        bigint order_has_product_customized_defined_id PK
        bigint order_id FK
        bigint product_id FK
        string item_1_to_100
    }
    order_has_approve {
        bigint order_approve_id PK
        bigint order_id FK
        bigint store_id FK
        bigint user_id FK
        boolean del_flag
        bigint status_id FK
        bigint supplier_id FK
        text remarks
        bigint workflow_steps_id FK
        boolean hq_confirmed
        boolean store_manager_confirmed
        string status_name
        boolean delivery_confirm
    }
    order_has_status {
        bigint order_status_id PK
        bigint order_id FK
        bigint status_id FK
        boolean del_flag
    }
    order_has_invoice {
        bigint invoice_order_id PK
        bigint order_id FK
        bigint invoice_id FK
        bigint product_id FK
        text delivery_slip_id
        boolean del_flag
        bigint delivery_id FK
        bigint delivery_time_id FK
        date billing_date
        string billing_target_month
        int billing_closing_day
        jsonb billing_rule
        date accounting_date
        string accounting_target_month
        int accounting_closing_day
        jsonb accounting_rule
        string tracking_no
        string tracking_status
    }
    order_has_posting_area {
        bigint order_posting_area_id PK
        bigint posting_area_id FK
        bigint order_id FK
        int posting_count
    }
    order_has_store {
        bigint order_store_id PK
        bigint order_id FK
        bigint store_id FK
        string address
        boolean del_flag
        boolean store_delivery
    }
    order_log {
        bigint log_id PK
        bigint user_id FK
        string descriptions
        string order_no FK
    }
    cart {
        bigint cart_id PK
        bigint user_id FK
        bigint product_id FK
        int quantity
        boolean del_flag
    }
    cart_tenant_define {
        bigint cart_tenant_define_id PK
        bigint cart_id FK
        string item_1_to_100
    }
    download_cart {
        bigint download_cart_id PK
        bigint user_id FK
        bigint product_id FK
        boolean del_flag
    }

    %% =========================================================
    %% 5. EXPENSE MANAGEMENT
    %% =========================================================
    expense {
        bigint expense_id PK
        string expense_no
        timestamp expense_date
        string title
        date chirashi_sale_start_date
        date chirashi_sale_end_date
        boolean will_do_posting
        date posting_delivery_start_date
        date posting_delivery_end_date
        int store_total_unit
        date store_delivery_date
        bigint delivery_time_id FK
        int estimate_posting_cost
        int estimate_printing_cost
        int estimate_delivery_cost
        int total_estimate_cost
        int posting_cost
        int printing_cost
        int delivery_cost
        int total_cost
        bigint tax_tax_id FK
        date data_register_end_date
        date first_time_approval_date
        date final_approval_date
        bigint user_id FK
        boolean del_flag
        bigint expense_category_expense_category_id FK
        text remarks
        int estimate_product_cost
        int total_product_cost
        int total_tax
        boolean over_budget
        boolean limit_budget
        bigint product_main_category_id FK
        text import_file_name
    }
    expense_category {
        bigint expense_category_id PK
        string expenses_category_name
        string note
        boolean del_flag
    }
    expense_has_category {
        bigint expense_category_link_id PK
        bigint expense_expense_id FK
        bigint category_id FK
        bigint expense_category_id FK
        boolean del_flag
    }
    expense_has_product {
        bigint product_expense_id PK
        bigint expense_expense_id FK
        bigint product_product_id FK
        bigint category_1
        bigint category_2
        bigint category_3
        bigint category_4
        bigint category_5
        date delivery_date
        int quantity
        int supplier_confirmed
        date confirmed_delivery_date
        int price
        text product_name
        text product_cd
        text supplier_name
        int hq_confirmed
        int deliver_confirmed
        string status_name
        boolean store_manager_confirmed
        boolean rejected
        boolean total_cost_reduced
        boolean rejected_confirm
    }
    expense_has_product_has_dept {
        bigint expense_product_dept_id PK
        bigint expense_has_product_product_expense_id FK
        bigint dept_dept_id FK
    }
    expense_has_product_defined {
        bigint expense_has_product_define_id PK
        bigint expense_has_product_product_expense_id FK
        string item_1_to_100
    }
    expense_has_product_customized_defined {
        bigint expense_has_product_customized_defined_id PK
        bigint expense_expense_id FK
        bigint product_product_id FK
        string item_1_to_100
    }
    expense_has_posting_area {
        bigint expense_posting_area_id PK
        bigint posting_area_posting_area_id FK
        bigint expense_expense_id FK
        int posting_count
    }
    expense_has_status {
        bigint expense_status_id PK
        bigint expense_expense_id FK
        boolean del_flag
        bigint status_status_id FK
    }
    expense_has_store {
        bigint expense_store_id PK
        bigint expense_expense_id FK
        bigint store_store_id FK
        string address
        boolean del_flag
        boolean store_delivery
    }
    expense_tenant_define {
        bigint expense_tenant_define_id PK
        bigint expense_expense_id FK
        string item_1_to_100
    }
    expense_has_invoice {
        bigint expense_invoice_id PK
        bigint expense_expense_id FK
        bigint invoice_invoice_id FK
        bigint product_product_id FK
        string delivery_slip_id
        bigint delivery_delivery_id FK
        bigint delivery_time_delivery_time_id FK
        date billing_date
        string billing_target_month
        int billing_closing_day
        jsonb billing_rule
        boolean del_flag
        date accounting_date
        string accounting_target_month
        int accounting_closing_day
        jsonb accounting_rule
    }
    expense_supplier {
        bigint expense_supplier_id PK
        date accounting_date
        int accounting_day
        int accounted_total_price
        int quantity
        int lots
        bigint product_id FK
        string product_code
        string product_name
        string size
        string material
        bigint category_id_1
        string category_name_1
        bigint supplier_id FK
        string supplier_name
        int tax_amount
    }

    %% =========================================================
    %% 6. WORKFLOWS & PROMOTIONAL
    %% =========================================================
    workflows {
        bigint id PK
        string name
        text description
        bigint initial_status_id
        text workflows_type
    }
    workflow_steps {
        bigint id PK
        bigint workflow_id FK
        int position
        string name
        string permission_type
        text description
        string approve_mode
        bigint approve_next_status_id
        string reject_mode
        bigint reject_next_status_id
        string step_type
        string step_field_value_approve
        string step_field_value_reject
        bigint order_status_blank_id
        bigint order_status_any_approved_id
        bigint order_status_all_rejected_id
    }
    workflow_step_product_rules {
        bigint id PK
        bigint workflow_step_id FK
        string side
        string action
        string field_name
        string aggregation
        string final_decision
        bigint final_status_id
        int position
    }
    workflow_notification_pattern {
        bigint workflow_notification_pattern_id PK
        bigint workflow_id FK
        bigint notification_pattern_id FK
    }
    status {
        bigint status_id PK
        text status
        text status_type
        boolean del_flag
        string status_key
    }

    dynamic_forms {
        bigint id PK
        string name
        string slug
        string description
        string status
        int version
        json meta
        bigint created_by
        bigint updated_by
        bigint product_main_category_id FK
    }
    dynamic_form_fields {
        bigint id PK
        bigint dynamic_form_id FK
        string key
        string label
        string type
        boolean required
        int order
        string placeholder
        string help
        string width
        json options
        json rules
        json meta
        bigint parent_field_id
        string role
    }
    dynamic_form_main {
        bigint dynamic_form_main_id PK
        bigint dynamic_form_id FK
        string create_order_no
        timestamp order_date
        string title
        timestamp deliver_date
        string subtitle
        bigint user_id FK
        boolean del_flag
        bigint workflow_id FK
        boolean store_manager_confirmed
        boolean hq_confirmed
        boolean deliver_confirmed
        boolean supplier_confirmed
        bigint supplier_id FK
        bigint dept_id FK
        date real_delivery_date
        boolean rejected_confirm
        boolean rejected
    }
    dynamic_form_data {
        bigint dynamic_form_data_id PK
        json data
        bigint dynamic_form_main_id FK
        boolean del_flag
        text comment
    }
    dynamic_form_main_status {
        bigint dynamic_form_main_status_id PK
        bigint dynamic_form_main_id FK
        bigint status_id FK
        bigint user_id FK
        boolean del_flag
    }
    dynamic_form_has_approve {
        bigint dynamic_form_approve_id PK
        bigint dynamic_form_main_id FK
        bigint store_id FK
        bigint user_id FK
        bigint supplier_id FK
        boolean store_manager_confirmed
        string remarks
        string status_name
        bigint workflow_steps_id FK
        boolean del_flag
        boolean rejected
    }

    %% =========================================================
    %% RELATIONSHIPS
    %% =========================================================
    
    %% Core & Users
    users }o--|| supplier : belongs_to
    
    %% Store
    store }o--|| store_group : belongs_to
    store }o--|| city : located_in
    store }o--|| store_area : located_in
    store ||--o{ store_has_user : has
    store ||--o{ store_has_posting_area : covers
    store ||--o{ store_tenant_define : has_meta
    city }o--|| prefecture : belongs_to
    posting_area }o--|| city : belongs_to
    users_has_dept }o--|| users : user
    users_has_dept }o--|| dept : dept

    %% Product
    product }o--|| supplier : supplied_by
    product }o--|| product_main_categories : classified_by
    product ||--o{ product_has_category : categorized_in
    product ||--o{ product_has_size : has_size
    product ||--o{ product_has_image : has_image
    product ||--o{ inventory : has_stock
    product ||--o{ product_paper : uses_paper
    product ||--o{ product_tenant_define : has_meta
    product ||--o{ product_has_prices : prices
    products_has_dept }o--|| product : item
    products_has_dept }o--|| dept : dept
    
    category }o--|| product_main_categories : belongs_to
    category_relationships }o--|| category : parent
    category_relationships }o--|| category : child
    product_main_categories }o--|| workflows : uses_workflow
    user_has_product_main_categories }o--|| users : user
    user_has_product_main_categories }o--|| product_main_categories : category

    %% Order (Standard)
    order }o--|| users : created_by
    order }o--|| product_main_categories : type
    order }o--|| delivery_time : delivery_time
    order }o--|| tax : tax
    order ||--|{ order_has_product : contains
    order ||--|{ order_has_approve : requires_approval
    order ||--|{ order_has_invoice : has_invoice
    order ||--|{ order_has_status : has_status
    order ||--|{ order_has_posting_area : targets
    order ||--|{ order_has_store : delivers_to
    order ||--|{ order_tenant_define : has_meta
    order ||--|{ order_has_product_customized_defined : customized
    order_has_product }o--|| product : item
    order_has_product ||--|{ order_has_product_defined : defined
    order_has_invoice }o--|| invoice : link
    order_has_invoice }o--|| product : item
    order_has_status }o--|| status : current_status
    order_log }o--|| order : tracks
    cart }o--|| users : belongs_to
    cart }o--|| product : contains
    cart ||--|{ cart_tenant_define : defined

    %% Expense
    expense }o--|| users : created_by
    expense }o--|| expense_category : category
    expense ||--|{ expense_has_product : contains
    expense ||--|{ expense_has_posting_area : targets
    expense ||--|{ expense_has_product_customized_defined : customized
    expense ||--|{ expense_has_store : delivers_to
    expense ||--|{ expense_has_status : statuses
    expense ||--|{ expense_tenant_define : meta
    expense ||--|{ expense_has_invoice : invoices
    expense ||--|{ expense_has_category : categories
    expense_has_product }o--|| product : item
    expense_has_product ||--|{ expense_has_product_has_dept : charged_to
    expense_has_product ||--|{ expense_has_product_defined : defined
    expense_has_product_has_dept }o--|| dept : department
    expense_supplier }o--|| product : item
    expense_supplier }o--|| supplier : supplier

    %% Workflow & Promo
    workflows ||--|{ workflow_steps : defines
    workflow_steps ||--|{ workflow_step_product_rules : has_rules
    dynamic_form_main }o--|| dynamic_forms : instance_of
    dynamic_form_main }o--|| workflows : flow
    dynamic_form_main }o--|| user_id : requested_by
    dynamic_form_main ||--|{ dynamic_form_has_approve : approval
    dynamic_form_main ||--|{ dynamic_form_data : data
    dynamic_form_main ||--|{ dynamic_form_main_status : status
    dynamic_forms }o--|| product_main_categories : category
    dynamic_form_fields }o--|| dynamic_forms : fields

    %% Permissions
    model_has_permissions }o--|| permissions : grant
    model_has_roles }o--|| roles : grant
    role_has_permissions }o--|| roles : role
    role_has_permissions }o--|| permissions : permission
```
