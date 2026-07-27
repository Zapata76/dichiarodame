/**
 * Purpose: Provides compact synthetic IBKR inputs shared by adapter and intake tests.
 * Boundaries:
 * - Contains no real account, person, or broker credentials.
 */
export const SYNTHETIC_IBKR_CSV = [
  '"BOF","Header","QueryName","FlexStatementVersion"',
  '"BOF","Data","Synthetic standard query","1"',
  '"AccountInformation","Header","Alias","Currency"',
  '"AccountInformation","Data","SYNTHETIC_LOCAL","EUR"',
  '"SecuritiesInfo","Header","Conid","SecurityIDType","SecurityID","Symbol","Description","Currency","AssetCategory"',
  '"SecuritiesInfo","Data","900001","ISIN","XS0000000100","SYN1","Synthetic Equity","USD","STK"',
  '"Trades","Header","TransactionID","TradeDate","SettleDateTarget","BuySell","Quantity","Proceeds","Currency","IBCommission","IBCommissionCurrency","Conid","SecurityIDType","SecurityID","Symbol","Description","AssetCategory"',
  '"Trades","Data","T-SYN-001","2025-01-10","2025-01-13","BUY","10","-1000.50","USD","-1.25","USD","900001","ISIN","XS0000000100","SYN1","Synthetic Equity","STK"',
  '"CashTransactions","Header","TransactionID","Type","Date","Amount","Currency","Conid","SecurityIDType","SecurityID","Symbol","Description","AssetCategory"',
  '"CashTransactions","Data","C-SYN-001","Dividends","2025-02-10","25.50","USD","900001","ISIN","XS0000000100","SYN1","Synthetic dividend","STK"',
  '"CashTransactions","Data","C-SYN-002","Withholding Tax","2025-02-10","-3.75","USD","900001","ISIN","XS0000000100","SYN1","Synthetic withholding","STK"',
  '"CashTransactions","Data","C-SYN-003","Broker Interest Received","2025-02-11","1.25","USD","","","","","Synthetic interest","CASH"',
  '"CashTransactions","Data","C-SYN-004","Other Fees","2025-02-12","-2.00","USD","","","","","Synthetic fee","CASH"',
  '"CashTransactions","Data","C-SYN-005","Deposit","2025-02-13","500.00","EUR","","","","","Synthetic deposit","CASH"',
  '"ForexTransactions","Header","TransactionID","Date","Amount","Currency","Description"',
  '"ForexTransactions","Data","F-SYN-001","2025-02-14","-100.00","USD","Synthetic FX conversion"',
  '"Transfers","Header","TransactionID","Direction","Date","Quantity","Amount","Currency","Conid","Symbol","Description","AssetCategory"',
  '"Transfers","Data","X-SYN-001","Inbound","2025-02-15","2","200.00","USD","900001","SYN1","Synthetic transfer","STK"',
  '"OpenPositions","Header","TransactionID","ReportDate","Quantity","Currency","Conid","SecurityIDType","SecurityID","Symbol","Description","AssetCategory"',
  '"OpenPositions","Data","P-SYN-001","2025-12-31","12","USD","900001","ISIN","XS0000000100","SYN1","Synthetic Equity","STK"',
  '"CorporateActions","Header","TransactionID","Type","Date","Quantity","Amount","Currency","Conid","Symbol","Description","AssetCategory"',
  '"CorporateActions","Data","A-SYN-001","Stock Split","2025-03-01","20","0","USD","900001","SYN1","Synthetic split","STK"',
  '"CorporateActions","Data","A-SYN-002","Complex Merger","2025-04-01","20","0","USD","900001","SYN1","Unsupported merger","STK"',
].join('\n');

export const SYNTHETIC_IBKR_XML = [
  '<?xml version="1.0" encoding="UTF-8"?>',
  '<FlexQueryResponse queryName="Synthetic">',
  '<FlexStatements><FlexStatement>',
  '<AccountInformation alias="SYNTHETIC_LOCAL" currency="EUR" />',
  '<Trade transactionID="TX-SYN-001" tradeDate="20250110"',
  ' settleDateTarget="20250113" buySell="SELL" quantity="-4"',
  ' proceeds="420.00" currency="USD" ibCommission="-1.10"',
  ' ibCommissionCurrency="USD" conid="900002"',
  ' securityIDType="ISIN" securityID="XS0000000200" symbol="SYN2"',
  ' description="Synthetic Equity Two" assetCategory="STK" />',
  '<OpenPosition transactionID="PX-SYN-001" reportDate="20251231"',
  ' quantity="6" currency="USD" conid="900002" symbol="SYN2" />',
  '<CorporateAction transactionID="AX-SYN-001"',
  ' type="Unknown Conversion" date="20250301" amount="0" currency="USD" />',
  '</FlexStatement></FlexStatements></FlexQueryResponse>',
].join('');

export const SYNTHETIC_HASH = 'a'.repeat(64);
