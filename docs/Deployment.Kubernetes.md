# Kubernetes Deployment Guide (Production) / Kubernetes デプロイメントガイド (本番環境)

This guide provides a detailed walkthrough for deploying the multi-tenant application to a Kubernetes cluster. It is structured for beginners to understand the core concepts and implementation details.
このガイドでは、マルチテナントアプリケーションをKubernetesクラスターにデプロイするための詳細な手順を説明します。初心者の方が基本概念と実装方法を理解できるように構成されています。

---

## 🏗 High-Level Architecture / システム構成案
- **App Pod**: Apache 2.4 + PHP 8.5.5-FPM (Single container or sidecar)
- **Database**: PostgreSQL 17 (Recommended: Managed service like RDS/Cloud SQL)
- **Cache**: Redis (Deployment or Managed service)
- **Ingress**: NGINX Ingress Controller with SSL (Let's Encrypt)
- **Storage**: Persistent Volume Claims (PVC) for tenant files

---

## 📦 1. Key Concepts for Beginners / 初心者のための基本概念

- **Pod (ポッド)**: The smallest deployable unit. It contains your application container.
  最小のデプロイ単位です。アプリケーションコンテナが含まれます。
- **Deployment (デプロイメント)**: Manages Pods. It ensures the specified number of Pods are running and handles updates.
  ポッドを管理します。指定した数のポッドが常に動いていることを保証し、更新を処理します。
- **Service (サービス)**: Provides a stable IP/DNS name to access Pods.
  ポッドにアクセスするための安定したIPやDNS名を提供します。
- **Ingress (イングレス)**: Acts as a gateway to route external traffic (HTTP/HTTPS) to your services.
  外部トラフィック（HTTP/HTTPS）をサービスに振り分けるゲートウェイです。
- **PVC (永続ボリューム要求)**: Requests disk space that lives longer than a Pod.
  ポッドの寿命を超えてデータを保存するためのディスク領域を要求します。

---

## 🚀 2. Deployment Steps / デプロイ手順

### Step 1: Build and Push Docker Image / イメージのビルドとプッシュ
First, create your production image and push it to a registry (Docker Hub, AWS ECR, etc.).
まず、本番用イメージを作成し、レジストリ（Docker Hub, AWS ECRなど）にプッシュします。

```bash
docker build -t your-registry/base-app:latest -f base_docker/Dockerfile .
docker push your-registry/base-app:latest
```

### Step 2: Create a Namespace / ネームスペースの作成
Isolate your application within the cluster.
クラスター内でアプリケーションを分離します。

```bash
kubectl create namespace base-app
```

### Step 3: Configure Secrets and ConfigMaps / 設定と機密情報の準備
Store your `.env` variables securely.
`.env` の変数を安全に保存します。

```bash
# Create a secret for sensitive data / 秘密情報用のシークレット作成
kubectl create secret generic app-secrets \
  --from-literal=APP_KEY=base64:yourkey... \
  --from-literal=DB_PASSWORD=yourpassword \
  -n base-app
```

---

## 🔒 3. SSL and Domain Configuration / SSLとドメイン設定

### Ingress for Multi-tenancy / マルチテナント用のIngress
To support multiple tenants (`tenant1.example.com`, `tenant2.example.com`), use a wildcard Ingress.
複数のテナントをサポートするために、ワイルドカードIngressを使用します。

```yaml
apiVersion: networking.k8s.io/v1
kind: Ingress
metadata:
  name: base-app-ingress
  namespace: base-app
  annotations:
    cert-manager.io/cluster-issuer: "letsencrypt-prod"
    kubernetes.io/ingress.class: nginx
spec:
  tls:
  - hosts:
    - "*.yourdomain.com"
    - "yourdomain.com"
    secretName: wildcard-tls-cert
  rules:
  - host: "*.yourdomain.com"
    http:
      paths:
      - path: /
        pathType: Prefix
        backend:
          service:
            name: app-service
            port:
              number: 80
```

### SSL with Cert-Manager / Cert-ManagerによるSSL
1. Install **cert-manager** in your cluster.
   クラスターに **cert-manager** をインストールします。
2. Configure a **ClusterIssuer** to automatically issue certificates from Let's Encrypt.
   Let's Encryptから証明書を自動発行するための **ClusterIssuer** を設定します。

---

## 💾 4. Persistent Storage / 永続ストレージ
Since each tenant has their own folder in `storage/tenants`, you must use a PVC with **ReadWriteMany (RWX)** if you scale to multiple Pods.
各テナントが `storage/tenants` に独自のフォルダを持つため、複数のポッドにスケールさせる場合は **ReadWriteMany (RWX)** 対応のPVCを使用する必要があります（例：AWS EFS, Azure Files, NFS）。

```yaml
apiVersion: v1
kind: PersistentVolumeClaim
metadata:
  name: tenant-storage-pvc
  namespace: base-app
spec:
  accessModes:
    - ReadWriteMany
  resources:
    requests:
      storage: 100Gi
```

---

## 🛠 5. Important Tips / 重要なヒント
- **Resource Limits**: Always set CPU and Memory limits in your manifests to prevent one Pod from crashing the whole Node.
  ポッドがノード全体を停止させないよう、必ずCPUとメモリの制限を設定してください。
- **Readiness/Liveness Probes**: Use the `/up` route (or a health check endpoint) to let K8s know if your App is healthy.
  `/up` ルートを使用して、Kubernetesにアプリの健康状態を知らせてください。
- **Horizontal Pod Autoscaler (HPA)**: Automatically scale your app pods based on traffic.
  トラフィックに基づいてアプリのポッドを自動的にスケールさせます。

---

## 🇯🇵 開発者へのメッセージ (Note for Developers)
Multi-tenancy in K8s requires careful domain and storage planning. Ensure your Ingress controller is correctly configured to handle wildcard routing to the Laravel middleware.
Kubernetesでのマルチテナンシーは、ドメインとストレージの慎重な計画が必要です。Ingressコントローラーがワイルドカードルーティングを正しくLaravelミドルウェアに渡すように設定されていることを確認してください。
