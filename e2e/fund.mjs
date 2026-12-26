// Sends `amount` raw from nano-node's public dev-network genesis to `to` (dev network only).
import { createBlock } from 'nanocurrency'
const [rpcUrl, to, amount] = process.argv.slice(2)
// test-fixture: nano-node's PUBLIC dev-network genesis key (nano/secure/network_params.cpp), worthless elsewhere
const KEY = '34F0A37AAD20F4A260F0A5B3CB3D7FB50673212263E58A380BC10474BB039CE4'
const GENESIS = 'nano_3e3j5tkog48pnny9dmfzj1r16pg8t1e76dz5tmac6iq689wyjfpiij4txtdo'
const rpc = async (body) => (await fetch(rpcUrl, { method: 'POST', body: JSON.stringify(body) })).json()
const { wallet } = await rpc({ action: 'wallet_create' })
await rpc({ action: 'wallet_add', wallet, key: KEY }) // the node votes with the genesis weight, so blocks confirm
const g = await rpc({ action: 'account_info', account: GENESIS })
const { work } = await rpc({ action: 'work_generate', hash: g.frontier, difficulty: 'ffc0000000000000' })
const b = createBlock(KEY, { previous: g.frontier, representative: GENESIS, balance: (BigInt(g.balance) - BigInt(amount)).toString(), link: to, work })
const r = await rpc({ action: 'process', json_block: 'true', subtype: 'send', block: b.block })
for (let i = 0; i < 60 && r.hash; i++) {
  const info = await rpc({ action: 'blocks_info', hashes: [r.hash] })
  if (info.blocks?.[r.hash]?.confirmed === 'true') break
  await new Promise((resolve) => setTimeout(resolve, 500))
}
console.log(r.hash || JSON.stringify(r))
