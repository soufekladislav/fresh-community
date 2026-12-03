<?php
defined('ABSPATH') || exit;
/** Bounded discovery of links from the operator's own homepage. Never overwrite manual fields. */
final class ARH_Enrich {
    public static function schedule(): void {
        if(!wp_next_scheduled('arh_enrich_tick')) wp_schedule_event(time()+60,'arh_five_minutes','arh_enrich_tick');
    }
    public static function tick(): void {
        if(get_transient('arh_enrich_lock'))return;
        set_transient('arh_enrich_lock',1,180);
        try {
            self::seed();
            $ids=get_posts(['post_type'=>'arh_resort','post_status'=>'publish','fields'=>'ids','posts_per_page'=>2,'orderby'=>'ID','order'=>'ASC','meta_query'=>['relation'=>'AND',['key'=>'_arh_official_url','compare'=>'EXISTS'],['relation'=>'OR',['key'=>'_arh_enriched_023_at','compare'=>'NOT EXISTS'],['key'=>'_arh_enriched_023_at','value'=>time()-86400,'compare'=>'<','type'=>'NUMERIC']]]]);
            foreach($ids as $id){
                $url=(string)get_post_meta($id,'_arh_official_url',true);
                update_post_meta($id,'_arh_enriched_023_at',time());
                if(!preg_match('~^https://~i',$url)||!class_exists('DOMDocument'))continue;
                $r=ARH_Extras::fetch($url,1000000);
                if(!$r){update_post_meta($id,'_arh_enrich_error','HTTP / přesměrování');continue;}
                $doc=ARH_Extras::doc($r['body']);if(!$doc)continue;
                ARH_Extras::discover((int)$id,$r['url'],$doc);
                ARH_Extras::refresh_price((int)$id,$r['url']);
                ARH_Extras::refresh_news((int)$id,$r['url']);
                delete_post_meta($id,'_arh_enrich_error');
            }
        }finally{delete_transient('arh_enrich_lock');}
    }
    private static function seed(): void {
        if(get_option('arh_seeded_022'))return;
        $rows=[
            ['Zermatt','CH','Valais',46.02,7.75,'https://www.matterhornparadise.ch/','Zermatt leží pod Matterhornem ve švýcarských Alpách.'],
            ['Davos Klosters','CH','Graubünden',46.80,9.83,'https://www.davosklostersmountains.ch/','Horské středisko v oblasti Davosu a Klosters.'],
            ['Verbier','CH','Valais',46.096,7.228,'https://www.verbier.ch/','Středisko v oblasti 4 Vallées.'],
            ['Saas-Fee','CH','Valais',46.108,7.927,'https://www.saas-fee.ch/','Vysokohorské středisko v údolí Saastal.'],
            ['Laax','CH','Graubünden',46.809,9.258,'https://www.flimslaax.com/','Lyžařská oblast Flims, Laax a Falera.'],
            ['Val Thorens','FR','Savojsko',45.30,6.58,'https://www.valthorens.com/','Vysokohorské středisko v oblasti Les 3 Vallées.'],
            ['Chamonix','FR','Horní Savojsko',45.92,6.87,'https://www.chamonix.com/','Horské město pod masivem Mont Blanc.'],
            ['Les Deux Alpes','FR','Isère',45.01,6.125,'https://www.les2alpes.com/','Vysokohorská lyžařská oblast v departementu Isère.'],
            ['Tignes','FR','Savojsko',45.47,6.906,'https://www.tignes.net/','Středisko propojené s Val d’Isère.'],
            ['Méribel','FR','Savojsko',45.396,6.565,'https://www.meribel.net/','Středisko v oblasti Les 3 Vallées.'],
            ['Klínovec','CZ','Krušné hory',50.394,12.969,'https://klinovec.cz/','Lyžařský areál na nejvyšším vrcholu Krušných hor.'],
            ['Jasná','SK','Nízké Tatry',48.97,19.58,'https://www.jasna.sk/','Lyžování na severní a jižní straně Chopku.']
        ];
        foreach($rows as [$name,$country,$region,$lat,$lng,$site,$intro]){
            $ids=get_posts(['post_type'=>'arh_resort','name'=>sanitize_title($name),'post_status'=>'any','fields'=>'ids','posts_per_page'=>1]);
            $id=$ids[0]??wp_insert_post(['post_type'=>'arh_resort','post_title'=>$name,'post_name'=>sanitize_title($name),'post_status'=>'publish'],true);
            if(is_wp_error($id)||!$id)continue;
            foreach(['country'=>$country,'region'=>$region,'lat'=>$lat,'lng'=>$lng,'official_url'=>$site,'intro'=>$intro] as $k=>$v)if(!get_post_meta($id,'_arh_'.$k,true))update_post_meta($id,'_arh_'.$k,$v);
        }
        update_option('arh_seeded_022',1,false);
    }
}
