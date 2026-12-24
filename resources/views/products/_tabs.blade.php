<x-tabs :items="[['Produk', route('products.index'), $on === 'produk'], ['Gudang dan stok', route('stock.index'), $on === 'stok'], ['Marketplace', route('market.index'), $on === 'market']]" />
