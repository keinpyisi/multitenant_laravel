<?php

namespace App\Enums;

/**
 * Enum Tenant
 *
 * Represents mermaid graph identifiers used for multi-tenant logic.
 * Useful for specifying a particular customized tenant or all tenants when performing operations.
 *
 * @enum string
 */
enum Mermaid: string
{
    case NOTI_MERMAID = <<<'MERMAID'
  %%{init: {'flowchart': {'htmlLabels': true}}}%%
  flowchart TB
      A["発注（本部承認待ち）"] -- 承認 --> B["本部承認（業者承認待ち）"]
      A -- 却下 --> C["本部却下"]

      B -- 承認 --> D["業者承認（出荷待ち）"]
      B -- 却下 --> E["業者却下"]

      D --> F["出荷確認（Deliver Gate）"]
      F -- 確認済み --> G["出荷完了"]
      F -- 強制却下 --> H["強制却下（与実績あり却下）"]

      C -- 発注者確認 --> I["却下確認済み"]
      E -- 発注者確認 --> I
      H -- 発注者確認 --> I

      C:::reject
      E:::reject
      H:::reject
      classDef reject fill:#fee2e2,stroke:#b91c1c,color:#7f1d1d
  MERMAID;

    case NOTI_MERMAID_FLOW = <<<'MERMAID'
  %%{init: {'flowchart': {'htmlLabels': true}}}%%
  flowchart TB
  classDef reject fill:#fee2e2,stroke:#b91c1c,color:#7f1d1d
  classDef notify fill:#dbeafe,stroke:#1d4ed8,color:#1e3a5f

  %% 状態
  A["発注"]
  B_OK["本部承認（OK）"]
  B_NG["本部却下（NG）"]
  C_OK["業者承認（OK）"]
  C_NG["業者却下（NG）"]
  D_OK["出荷確認（Deliver Gate）"]
  E_CONF["却下確認（発注者）"]

  %% 通知ノード
  N_HQ["通知 → 本部ユーザー"]:::notify
  N_SHOP["通知 → 発注者（店舗）ユーザー"]:::notify
  N_SUPP["通知 → 対象業者ユーザー"]:::notify

  %% 1) 発注時 → 本部へ通知
  A --> N_HQ

  %% 2) 本部承認（OK）→ 店舗・業者へ通知
  A --> B_OK
  B_OK --> N_SHOP
  B_OK --> N_SUPP

  %% 3) 本部却下（NG）→ 店舗へ通知
  A --> B_NG
  B_NG:::reject --> N_SHOP

  %% 4) 業者承認（OK/NG）→ 店舗へ通知
  B_OK --> C_OK
  B_OK --> C_NG
  C_OK --> N_SHOP
  C_NG:::reject --> N_SHOP

  %% 5) 出荷確認（Deliver Gate）→ 店舗へ通知
  C_OK --> D_OK
  D_OK --> N_SHOP

  %% 6) 却下確認（発注者が確認）
  B_NG --> E_CONF
  C_NG --> E_CONF
  E_CONF --> N_SHOP

  MERMAID;

    /**
     * Get the string representation of the tenant.
     *
     * @return string The underlying value (e.g., '', 'ascon')
     */
    public function toString(): string
    {
        return $this->value;
    }
}
