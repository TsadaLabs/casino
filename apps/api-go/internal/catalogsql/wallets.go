package catalogsql

// WalletList projects the owner's wallets with the viewer's selection.
const WalletList = `SELECT w.id,w.currency_id,coalesce(nullif(w.type,''),'funds') AS type,
    coalesce(w.balance_minor,0) AS balance_minor, coalesce(u.selected_wallet_id=w.id,false) AS is_selected,
    (SELECT row_to_json(cur) FROM (SELECT ` + CurrencyFields + `) cur) AS currency
    FROM wallets w JOIN currencies c ON c.id=w.currency_id JOIN users u ON u.id=$2
    WHERE w.user_id=$1 ORDER BY w.id`
