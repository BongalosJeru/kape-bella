<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Access Denied — Kapé Bella</title>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=Be+Vietnam+Pro:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    /* ── BLURRED FAKE BG — mimics the inventory page ── */
    body {
      font-family: 'Be Vietnam Pro', sans-serif;
      background: #2C1810;
      min-height: 100vh;
      overflow: hidden;
    }

    /* Blurred page preview layer */
    .page-preview {
      position: fixed;
      inset: 0;
      z-index: 0;
      filter: blur(6px) brightness(0.45) saturate(60%);
      pointer-events: none;
      overflow: hidden;
    }

    /* Fake header */
    .fp-header {
      height: 70px;
      background: rgba(44,24,16,0.95);
      border-bottom: 1px solid rgba(196,133,74,0.22);
      display: flex; align-items: center; gap: 14px; padding: 0 28px;
    }
    .fp-logo { width: 80px; height: 46px; background: rgba(196,133,74,0.25); border-radius: 8px; }
    .fp-brand { display: flex; flex-direction: column; gap: 4px; }
    .fp-brand-name { width: 90px; height: 14px; background: rgba(245,236,215,0.4); border-radius: 3px; }
    .fp-brand-sub  { width: 120px; height: 8px;  background: rgba(196,133,74,0.35); border-radius: 3px; }
    .fp-title { width: 100px; height: 20px; background: rgba(245,236,215,0.3); border-radius: 4px; margin-left: 12px; }
    .fp-user { margin-left: auto; display: flex; gap: 8px; align-items: center; }
    .fp-user-txt { width: 110px; height: 10px; background: rgba(245,236,215,0.2); border-radius: 3px; }
    .fp-badge { width: 48px; height: 18px; background: rgba(196,133,74,0.2); border-radius: 20px; }

    /* Fake body */
    .fp-body { display: flex; height: calc(100vh - 70px); }

    /* Fake sidebar */
    .fp-sidebar {
      width: 200px; flex-shrink: 0;
      background: rgba(22,10,5,0.85);
      border-right: 1px solid rgba(196,133,74,0.18);
      padding: 28px 12px; display: flex; flex-direction: column; gap: 6px;
    }
    .fp-nav-lbl { width: 70px; height: 7px; background: rgba(196,133,74,0.3); border-radius: 3px; margin-bottom: 8px; }
    .fp-nav-item {
      height: 40px; border-radius: 9px;
      background: rgba(245,236,215,0.05);
      display: flex; align-items: center; gap: 10px; padding: 0 12px;
    }
    .fp-nav-item.active { background: rgba(196,133,74,0.18); }
    .fp-nav-icon { width: 16px; height: 16px; background: rgba(245,236,215,0.2); border-radius: 3px; }
    .fp-nav-text { height: 9px; border-radius: 3px; background: rgba(245,236,215,0.18); }
    .fp-nav-div { height: 1px; background: rgba(196,133,74,0.2); margin: 6px 0; }

    /* Fake content */
    .fp-content {
      flex: 1; padding: 26px 30px;
      background: url('../background.jpg') no-repeat center center;
      background-size: cover;
      position: relative;
    }
    .fp-content::before {
      content: ''; position: absolute; inset: 0;
      background: rgba(20,12,8,0.72); backdrop-filter: blur(3px);
    }
    .fp-inner { position: relative; z-index: 1; display: flex; flex-direction: column; gap: 18px; }

    /* Fake panels */
    .fp-panel {
      background: linear-gradient(145deg, rgba(126,82,78,0.22), rgba(20,10,6,0.65));
      border: 1px solid rgba(196,133,74,0.2);
      border-radius: 12px; padding: 20px 22px;
    }
    .fp-panel-title { height: 14px; width: 120px; background: rgba(245,236,215,0.3); border-radius: 3px; margin-bottom: 16px; }
    .fp-row { display: flex; gap: 12px; margin-bottom: 10px; }
    .fp-input { height: 38px; border-radius: 7px; background: rgba(30,14,8,0.75); border: 1px solid rgba(196,133,74,0.28); flex: 1; }
    .fp-btn { width: 110px; height: 38px; border-radius: 7px; background: linear-gradient(135deg,rgba(196,133,74,0.6),rgba(168,97,46,0.6)); flex-shrink: 0; }
    .fp-table { width: 100%; border-collapse: collapse; }
    .fp-table th { height: 36px; background: rgba(10,4,2,0.9); border-bottom: 2px solid rgba(196,133,74,0.3); }
    .fp-table td { height: 40px; border-bottom: 1px solid rgba(196,133,74,0.1); }
    .fp-table tr:nth-child(odd) td { background: rgba(196,133,74,0.03); }
    .fp-cell { height: 10px; border-radius: 3px; background: rgba(245,236,215,0.15); margin: 0 14px; }
    .fp-cell.hi { background: rgba(196,133,74,0.35); }

    /* ── MODAL OVERLAY ── */
    .overlay {
      position: fixed; inset: 0; z-index: 100;
      display: flex; align-items: center; justify-content: center;
      background: rgba(20,10,6,0.3);
    }

    /* ── MODAL CARD ── */
    .modal {
      background: linear-gradient(145deg, rgba(44,24,16,0.97), rgba(30,14,8,0.99));
      border: 1px solid rgba(196,133,74,0.35);
      border-radius: 18px;
      padding: 44px 40px 36px;
      max-width: 400px; width: 90%;
      text-align: center;
      box-shadow: 0 24px 60px rgba(0,0,0,0.6), 0 0 0 1px rgba(196,133,74,0.1) inset;
      position: relative;
      animation: slideUp 0.35s cubic-bezier(0.16,1,0.3,1);
    }
    @keyframes slideUp {
      from { opacity:0; transform:translateY(24px) scale(0.97); }
      to   { opacity:1; transform:translateY(0)    scale(1); }
    }

    .modal-icon {
      width: 68px; height: 68px; border-radius: 50%;
      background: rgba(200,80,80,0.12);
      border: 2px solid rgba(200,80,80,0.3);
      display: flex; align-items: center; justify-content: center;
      font-size: 2rem; margin: 0 auto 20px;
    }

    .modal h1 {
      font-family: 'Playfair Display', serif;
      font-size: 1.55rem; font-weight: 700;
      color: #F5ECD7;
      margin-bottom: 10px;
      text-shadow: 0 1px 4px rgba(0,0,0,0.4);
    }

    .modal .role-line {
      font-size: 0.75rem; font-weight: 600;
      letter-spacing: 0.12em; text-transform: uppercase;
      color: #C4854A; margin-bottom: 14px;
    }

    .modal p {
      font-size: 0.87rem; color: rgba(245,236,215,0.55);
      line-height: 1.65; margin-bottom: 28px;
    }

    .modal p strong { color: rgba(245,236,215,0.8); }

    .modal-divider {
      height: 1px;
      background: linear-gradient(90deg, transparent, rgba(196,133,74,0.25), transparent);
      margin-bottom: 24px;
    }

    .modal-actions { display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; }

    .btn-back {
      display: inline-flex; align-items: center; gap: 7px;
      text-decoration: none;
      padding: 10px 24px;
      background: linear-gradient(135deg, #C4854A, #a8612e);
      color: #2C1810;
      border-radius: 9px;
      font-family: 'Be Vietnam Pro', sans-serif;
      font-weight: 700; font-size: 0.84rem;
      box-shadow: 0 4px 14px rgba(196,133,74,0.25);
      transition: opacity 0.18s, transform 0.15s;
    }
    .btn-back:hover { opacity: 0.88; transform: translateY(-1px); }

    .btn-logout {
      display: inline-flex; align-items: center; gap: 7px;
      text-decoration: none;
      padding: 10px 20px;
      background: rgba(200,80,80,0.1);
      color: #f08080;
      border: 1px solid rgba(200,80,80,0.28);
      border-radius: 9px;
      font-family: 'Be Vietnam Pro', sans-serif;
      font-weight: 600; font-size: 0.84rem;
      transition: background 0.18s, transform 0.15s;
    }
    .btn-logout:hover { background: rgba(200,80,80,0.22); transform: translateY(-1px); }

    .modal-footer {
      margin-top: 22px;
      font-size: 0.7rem; color: rgba(245,236,215,0.2);
      letter-spacing: 0.04em;
    }
  </style>
</head>
<body>

  <!-- BLURRED BACKGROUND — looks like the inventory page -->
  <div class="page-preview">
    <div class="fp-header">
      <div class="fp-logo"></div>
      <div class="fp-brand"><div class="fp-brand-name"></div><div class="fp-brand-sub"></div></div>
      <div class="fp-title"></div>
      <div class="fp-user"><div class="fp-user-txt"></div><div class="fp-badge"></div></div>
    </div>
    <div class="fp-body">
      <div class="fp-sidebar">
        <div class="fp-nav-lbl"></div>
        <div class="fp-nav-item"><div class="fp-nav-icon"></div><div class="fp-nav-text" style="width:70px"></div></div>
        <div class="fp-nav-item active"><div class="fp-nav-icon"></div><div class="fp-nav-text" style="width:110px"></div></div>
        <div class="fp-nav-item"><div class="fp-nav-icon"></div><div class="fp-nav-text" style="width:50px"></div></div>
        <div class="fp-nav-div"></div>
        <div class="fp-nav-item"><div class="fp-nav-icon"></div><div class="fp-nav-text" style="width:80px"></div></div>
        <div class="fp-nav-item"><div class="fp-nav-icon"></div><div class="fp-nav-text" style="width:55px"></div></div>
      </div>
      <div class="fp-content">
        <div class="fp-inner">
          <div class="fp-panel">
            <div class="fp-panel-title"></div>
            <div class="fp-row">
              <div class="fp-input"></div>
              <div class="fp-input"></div>
              <div class="fp-input" style="max-width:110px"></div>
              <div class="fp-input" style="max-width:110px"></div>
              <div class="fp-btn"></div>
            </div>
          </div>
          <div class="fp-panel">
            <div class="fp-panel-title"></div>
            <table class="fp-table">
              <thead><tr><th></th><th></th><th></th><th></th><th></th><th></th><th></th><th></th><th></th><th></th></tr></thead>
              <tbody>
                <?php for($i=0;$i<6;$i++): ?>
                <tr>
                  <td><div class="fp-cell hi"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                  <td><div class="fp-cell"></div></td>
                </tr>
                <?php endfor; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- ACCESS DENIED MODAL -->
  <div class="overlay">
    <div class="modal">
      <div class="modal-icon">🔒</div>
      <div class="role-line">Access Restricted</div>
      <h1>Customer Orders is Off-Limits</h1>
      <div class="modal-divider"></div>
      <p>
        Your account role doesn't include access to the <strong>Customer Orders</strong> page.<br><br>
        Only <strong>Owner</strong> and <strong>Staff</strong> accounts can place and manage orders. If you need access, please contact your administrator.
      </p>
      <div class="modal-actions">
        <a href="../loginpage.php" class="btn-back">← Back to Login</a>
        <a href="../logout.php" class="btn-logout">Sign Out</a>
      </div>
      <div class="modal-footer">Kapé Bella Management System</div>
    </div>
  </div>

</body>
</html>
