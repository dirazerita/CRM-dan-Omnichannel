<?php

namespace App\Omni\Drivers;

use App\Models\ProductLink;
use Carbon\Carbon;

/** Marketplace yang pesanan dan stoknya bisa disamakan dengan aplikasi ini. */
interface SellsGoods
{
    /**
     * Pesanan yang berubah sejak waktu tertentu.
     *
     * @return iterable<array{id:string,status:string,raw:string,paid:bool,buyer_id:?string,buyer:?string,name:?string,phone:?string,address:?string,city:?string,total:float,shipping:float,courier:?string,awb:?string,at:?Carbon,items:list<array{item_id:string,model_id:string,sku:?string,name:string,qty:int,price:float}>}>
     */
    public function orders(Carbon $since): iterable;

    /** @return iterable<array{item_id:string,model_id:string,sku:?string,name:string,price:float,stock:?int,meta?:array}> */
    public function listings(): iterable;

    public function pushStock(ProductLink $link, int $stock): void;
}
